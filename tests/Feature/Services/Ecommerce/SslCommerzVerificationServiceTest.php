<?php

namespace Tests\Feature\Services\Ecommerce;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Services\Ecommerce\SslCommerz\SslCommerzVerificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SslCommerzVerificationServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sslcommerz.apiDomain' => 'https://securepay.sslcommerz.com',
            'sslcommerz.apiCredentials.store_id' => 'store',
            'sslcommerz.apiCredentials.store_password' => 'secret',
        ]);

        Schema::dropAllTables();
        Schema::create('order_payment_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('payment_method');
            $table->decimal('amount', 12, 2);
            $table->string('transaction_id')->nullable();
            $table->unsignedTinyInteger('status')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamps();
        });
    }

    private function order(array $attributes = []): Order
    {
        return (new Order)->forceFill(array_merge([
            'id' => 2072,
            'invoice_number' => 'ORD-20261209-002072',
            'payment_method' => 'online',
            'transaction_id' => 'TRAN2072',
            'grand_total' => 5169,
            'total_booking_amount' => 0,
            'payable_amount' => 5169,
            'due_amount' => 0,
        ], $attributes));
    }

    private function transaction(array $overrides = []): array
    {
        return array_merge([
            'status' => 'VALIDATED',
            'tran_id' => 'TRAN2072',
            'tran_date' => '2026-12-09 13:27:22',
            'validated_on' => '2026-12-09 13:39:57',
            'amount' => '5169.00',
            'store_amount' => '5091.47',
            'bank_tran_id' => '2512091327220KxTNqgRx1D7',
            'card_no' => '432149XXXXXX0667',
            'card_type' => 'VISA-Mutual Trust Bank Limited',
            'card_brand' => 'VISA',
            'card_issuer' => 'Eastern Bank PLC',
            'risk_title' => 'Safe',
            'risk_level' => '0',
            'error' => '',
        ], $overrides);
    }

    private function fakeSslCommerz(array $elements): void
    {
        Http::fake(['*' => Http::response([
            'APIConnect' => 'DONE',
            'no_of_trans_found' => count($elements),
            'element' => $elements,
        ])]);
    }

    public function test_a_validated_payment_for_the_full_total_is_fully_paid_and_masked(): void
    {
        $this->fakeSslCommerz([$this->transaction()]);

        $result = app(SslCommerzVerificationService::class)->verify($this->order());

        $this->assertSame('fully_paid', $result['summary']['verdict']);
        $this->assertSame(5169.0, $result['summary']['paid_on_gateway']);
        $this->assertFalse($result['summary']['unrecorded']);

        $payment = $result['payments'][0];
        $this->assertTrue($payment['completed']);
        $this->assertTrue($payment['confirmed_by_us']);
        $this->assertSame('••••0667', $payment['card_no']);
        $this->assertSame('••••x1D7', $payment['bank_tran_id']);
        $this->assertSame(77.53, $payment['fee']);
        $this->assertSame('9 Dec 2026, 1:27:22 PM', $payment['paid_at']);

        $json = json_encode($result);
        $this->assertStringNotContainsString('432149', $json);
        $this->assertStringNotContainsString('0KxTNqgRx1D7', $json);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/validator/api/merchantTransIDvalidationAPI.php')
            && $request['tran_id'] === 'TRAN2072'
            && $request['store_id'] === 'store');
    }

    public function test_a_paid_booking_amount_is_partially_paid(): void
    {
        $this->fakeSslCommerz([$this->transaction(['amount' => '500.00', 'store_amount' => '492.50'])]);

        $result = app(SslCommerzVerificationService::class)->verify(
            $this->order(['grand_total' => 4320, 'total_booking_amount' => 500, 'payable_amount' => 500, 'due_amount' => 3820])
        );

        $this->assertSame('partially_paid', $result['summary']['verdict']);
        $this->assertSame(3820.0, $result['summary']['remaining']);
        $this->assertFalse($result['summary']['unrecorded']);
    }

    public function test_a_payment_missing_from_our_records_is_flagged(): void
    {
        $this->fakeSslCommerz([$this->transaction(['status' => 'VALID', 'validated_on' => '0000-00-00 00:00:00'])]);

        $result = app(SslCommerzVerificationService::class)->verify($this->order(['payable_amount' => 0, 'due_amount' => 5169]));

        $this->assertTrue($result['summary']['unrecorded']);
        $this->assertSame('fully_paid', $result['summary']['verdict']);
        $this->assertFalse($result['payments'][0]['confirmed_by_us']);
        $this->assertNull($result['payments'][0]['validated_at']);
    }

    public function test_failed_and_cancelled_attempts_do_not_count(): void
    {
        $this->fakeSslCommerz([
            $this->transaction(['status' => 'FAILED', 'error' => 'Insufficient balance']),
            $this->transaction(['status' => 'CANCELLED']),
        ]);

        $result = app(SslCommerzVerificationService::class)->verify($this->order(['payable_amount' => 0, 'due_amount' => 5169]));

        $this->assertCount(2, $result['payments']);
        $this->assertSame('not_paid', $result['summary']['verdict']);
        $this->assertSame('Insufficient balance', $result['payments'][0]['error']);
        $this->assertFalse($result['summary']['unrecorded']);
    }

    public function test_a_refused_request_is_reported(): void
    {
        Http::fake(['*' => Http::response(['APIConnect' => 'INVALID_REQUEST'])]);

        $this->expectException(GeneralException::class);
        $this->expectExceptionMessage('SSLCommerz refused the request: INVALID_REQUEST');

        app(SslCommerzVerificationService::class)->verify($this->order());
    }

    public function test_an_order_without_a_transaction_is_reported(): void
    {
        Http::fake();

        $this->expectException(GeneralException::class);
        $this->expectExceptionMessage('No SSLCommerz payment was started for this order.');

        app(SslCommerzVerificationService::class)->verify($this->order(['transaction_id' => null]));
    }
}
