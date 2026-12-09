<?php

namespace Tests\Feature\Services\Ecommerce;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use App\Services\Ecommerce\Bkash\BkashVerificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BkashVerificationServiceTest extends TestCase
{
    private const string BASE = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bkash' => [
            'base_url' => self::BASE,
            'username' => 'merchant',
            'password' => 'secret',
            'app_key' => 'app-key',
            'app_secret' => 'app-secret',
        ]]);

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
            'id' => 2067,
            'invoice_number' => 'ORD-20261208-002067',
            'payment_method' => 'bkash',
            'paymentId' => 'TR0011PAYMENT1',
            'grand_total' => 520,
            'payable_amount' => 520,
            'due_amount' => 0,
        ], $attributes));
    }

    private function bkashStatus(string $paymentId, string $amount, array $overrides = []): array
    {
        return array_merge([
            'paymentID' => $paymentId,
            'trxID' => 'DL83KJ4ZH3',
            'paymentCreateTime' => '2026-12-08T21:50:26:217 GMT+0600',
            'paymentExecuteTime' => '2026-12-08T21:51:21:140 GMT+0600',
            'amount' => $amount,
            'merchantInvoice' => 'ORD-20261208-002067',
            'transactionStatus' => 'Completed',
            'serviceFee' => '0.00',
            'maxRefundableAmount' => $amount,
            'verificationStatus' => 'Complete',
            'payerAccount' => '01751478644',
            'statusCode' => '0000',
            'statusMessage' => 'Successful',
        ], $overrides);
    }

    private function fakeBkash(array $statusesByPaymentId): void
    {
        Http::fake(function (Request $request) use ($statusesByPaymentId) {
            if (str_ends_with($request->url(), '/token/grant')) {
                return Http::response(['id_token' => 'token-1', 'statusCode' => '0000']);
            }

            return Http::response($statusesByPaymentId[$request['paymentID']] ?? ['statusCode' => '2056', 'statusMessage' => 'Invalid Payment ID']);
        });
    }

    public function test_a_completed_payment_for_the_full_total_is_fully_paid_and_masked(): void
    {
        $this->fakeBkash(['TR0011PAYMENT1' => $this->bkashStatus('TR0011PAYMENT1', '520.00')]);

        $result = app(BkashVerificationService::class)->verify($this->order());

        $this->assertSame('fully_paid', $result['summary']['verdict']);
        $this->assertSame(520.0, $result['summary']['paid_on_bkash']);
        $this->assertSame(0.0, $result['summary']['remaining']);

        $payment = $result['payments'][0];
        $this->assertTrue($payment['completed']);
        $this->assertTrue($payment['invoice_matches']);
        $this->assertSame('••••8644', $payment['payer_account']);
        $this->assertSame('••••4ZH3', $payment['trx_id']);
        $this->assertSame('8 Dec 2026, 9:51:21 PM', $payment['paid_at']);

        // Full numbers never leave the service.
        $json = json_encode($result);
        $this->assertStringNotContainsString('01751478644', $json);
        $this->assertStringNotContainsString('DL83KJ4ZH3', $json);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/token/grant')
            && $request->header('username') === ['merchant']
            && $request['app_key'] === 'app-key');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payment/status')
            && $request->header('Authorization') === ['token-1']
            && $request->header('X-APP-Key') === ['app-key']);
    }

    public function test_a_due_paid_later_adds_up_across_payments(): void
    {
        OrderPaymentHistory::create([
            'order_id' => 2067, 'payment_method' => 'bkash', 'amount' => 200,
            'gateway_response' => ['paymentID' => 'TR0011FIRST'],
        ]);
        $this->fakeBkash([
            'TR0011FIRST' => $this->bkashStatus('TR0011FIRST', '200.00'),
            'TR0011PAYMENT1' => $this->bkashStatus('TR0011PAYMENT1', '320.00'),
        ]);

        $result = app(BkashVerificationService::class)->verify($this->order());

        $this->assertCount(2, $result['payments']);
        $this->assertSame(520.0, $result['summary']['paid_on_bkash']);
        $this->assertSame('fully_paid', $result['summary']['verdict']);
    }

    public function test_a_failed_attempt_or_another_invoice_does_not_count_as_paid(): void
    {
        OrderPaymentHistory::create([
            'order_id' => 2067, 'payment_method' => 'bkash', 'amount' => 200,
            'gateway_response' => ['paymentID' => 'TR0011OTHER'],
        ]);
        $this->fakeBkash([
            'TR0011OTHER' => $this->bkashStatus('TR0011OTHER', '200.00', ['merchantInvoice' => 'ORD-SOMETHING-ELSE']),
            'TR0011PAYMENT1' => $this->bkashStatus('TR0011PAYMENT1', '520.00', ['transactionStatus' => 'Initiated', 'trxID' => null]),
        ]);

        $result = app(BkashVerificationService::class)->verify($this->order());

        $this->assertFalse($result['payments'][0]['invoice_matches']);
        $this->assertFalse($result['payments'][1]['completed']);
        $this->assertNull($result['payments'][1]['trx_id']);
        $this->assertSame('not_paid', $result['summary']['verdict']);
        $this->assertSame(520.0, $result['summary']['remaining']);
    }

    public function test_less_than_the_total_is_partially_paid(): void
    {
        $this->fakeBkash(['TR0011PAYMENT1' => $this->bkashStatus('TR0011PAYMENT1', '300.00')]);

        $result = app(BkashVerificationService::class)->verify($this->order());

        $this->assertSame('partially_paid', $result['summary']['verdict']);
        $this->assertSame(220.0, $result['summary']['remaining']);
    }

    public function test_an_expired_token_is_renewed_once(): void
    {
        $grants = 0;
        $calls = 0;
        Http::fake(function (Request $request) use (&$grants, &$calls) {
            if (str_ends_with($request->url(), '/token/grant')) {
                $grants++;

                return Http::response(['id_token' => 'token-'.$grants]);
            }

            $calls++;

            return $request->header('Authorization') === ['token-1']
                ? Http::response(['message' => 'The incoming token has expired'], 401)
                : Http::response($this->bkashStatus('TR0011PAYMENT1', '520.00'));
        });

        $result = app(BkashVerificationService::class)->verify($this->order());

        $this->assertSame(2, $grants);
        $this->assertSame(2, $calls);
        $this->assertSame('fully_paid', $result['summary']['verdict']);
    }

    public function test_an_order_without_a_bkash_payment_is_reported(): void
    {
        Http::fake();

        $this->expectException(GeneralException::class);
        $this->expectExceptionMessage('No bKash payment was started for this order.');

        app(BkashVerificationService::class)->verify($this->order(['paymentId' => null]));
    }
}
