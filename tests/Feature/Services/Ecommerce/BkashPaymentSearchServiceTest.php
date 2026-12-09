<?php

namespace Tests\Feature\Services\Ecommerce;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use App\Services\Ecommerce\Bkash\BkashPaymentSearchService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BkashPaymentSearchServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bkash' => [
            'base_url' => 'https://tokenized.pay.bka.sh/v1.2.0-beta',
            'username' => 'merchant',
            'password' => 'secret',
            'app_key' => 'app-key',
            'app_secret' => 'app-secret',
        ]]);

        Schema::dropAllTables();
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('payment_method')->nullable();
            $table->unsignedTinyInteger('status')->default(2);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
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

        DB::table('contacts')->insert([
            ['id' => 1, 'name' => 'Most. Saida Akter'],
            ['id' => 2, 'name' => 'Someone Else'],
        ]);
        DB::table('orders')->insert([
            ['id' => 2067, 'invoice_number' => 'ORD-20261208-002067', 'contact_id' => 1, 'payment_method' => 'bkash', 'status' => 4, 'grand_total' => 520],
            ['id' => 2050, 'invoice_number' => 'ORD-20261205-002050', 'contact_id' => 2, 'payment_method' => 'bkash', 'status' => 7, 'grand_total' => 900],
        ]);

        $this->payment(2067, 'DL83KJ4ZH3', '01751478644', '520.00');
        $this->payment(2050, 'DK11AB22CD', '01999998644', '900.00');
    }

    private function payment(int $orderId, string $trxId, string $payer, string $amount): void
    {
        OrderPaymentHistory::create([
            'order_id' => $orderId,
            'payment_method' => 'bkash',
            'amount' => $amount,
            'transaction_id' => $trxId,
            'status' => 3,
            'gateway_response' => [
                'trxID' => $trxId,
                'amount' => $amount,
                'payerAccount' => $payer,
                'customerMsisdn' => $payer,
                'transactionStatus' => 'Completed',
                'paymentExecuteTime' => '2026-12-08T21:51:21:140 GMT+0600',
            ],
        ]);
    }

    private function search(string $query): array
    {
        return app(BkashPaymentSearchService::class)->search($query);
    }

    public function test_a_full_number_finds_only_that_payers_payments_masked(): void
    {
        Http::fake();

        $result = $this->search('01751-478644');

        $this->assertSame('number', $result['query_type']);
        $this->assertCount(1, $result['results']);
        $row = $result['results'][0];
        $this->assertSame('ORD-20261208-002067', $row['invoice_number']);
        $this->assertSame('Most. Saida Akter', $row['customer_name']);
        $this->assertSame('Approved', $row['order_status']);
        $this->assertSame(520.0, $row['amount']);
        $this->assertSame('••••8644', $row['payer_account']);
        $this->assertSame('••••4ZH3', $row['trx_id']);
        $this->assertSame('8 Dec 2026, 9:51:21 PM', $row['paid_at']);
        $this->assertStringNotContainsString('01751478644', json_encode($result));

        Http::assertNothingSent();
    }

    public function test_a_number_with_the_country_code_is_the_same_number(): void
    {
        Http::fake();

        $this->assertCount(1, $this->search('+8801751478644')['results']);
    }

    public function test_last_four_digits_find_every_payer_ending_in_them(): void
    {
        Http::fake();

        $result = $this->search('8644');

        $this->assertSame('last4', $result['query_type']);
        $this->assertSame(['ORD-20261205-002050', 'ORD-20261208-002067'], array_column($result['results'], 'invoice_number'));
    }

    public function test_a_trx_id_is_matched_in_our_records_and_looked_up_live_on_bkash(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token/grant')) {
                return Http::response(['id_token' => 'token-1']);
            }

            return Http::response([
                'trxID' => 'DL83KJ4ZH3',
                'completedTime' => '2026-12-08T21:51:21:000 GMT+0600',
                'transactionType' => 'bKash Tokenized Checkout via API',
                'customerMsisdn' => '8801751478644',
                'transactionStatus' => 'Completed',
                'amount' => '520.00',
                'serviceFee' => '0.00',
                'statusCode' => '0000',
                'statusMessage' => 'Successful',
            ]);
        });

        $result = $this->search('dl83kj4zh3');

        $this->assertSame('trx', $result['query_type']);
        $this->assertSame(['ORD-20261208-002067'], array_column($result['results'], 'invoice_number'));
        $this->assertTrue($result['bkash']['found']);
        $this->assertTrue($result['bkash']['completed']);
        $this->assertSame(520.0, $result['bkash']['amount']);
        $this->assertSame('••••8644', $result['bkash']['payer_account']);
        $this->assertStringNotContainsString('8801751478644', json_encode($result));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/general/searchTransaction')
            && $request['trxID'] === 'DL83KJ4ZH3');
    }

    public function test_a_trx_id_bkash_does_not_know_is_reported_not_found(): void
    {
        Http::fake(fn (Request $request) => str_ends_with($request->url(), '/token/grant')
            ? Http::response(['id_token' => 'token-1'])
            : Http::response(['statusCode' => '2117', 'statusMessage' => 'Invalid trxID']));

        $result = $this->search('ZZ99ZZ99ZZ');

        $this->assertSame([], $result['results']);
        $this->assertFalse($result['bkash']['found']);
        $this->assertSame('Invalid trxID', $result['bkash']['status_message']);
    }

    public function test_anything_else_is_rejected(): void
    {
        Http::fake();

        $this->expectException(GeneralException::class);
        $this->search('123');
    }
}
