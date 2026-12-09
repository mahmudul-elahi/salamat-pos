<?php

namespace Tests\Feature\Services\Ecommerce;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use App\Services\Ecommerce\SslCommerz\SslCommerzPaymentSearchService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SslCommerzPaymentSearchServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Schema::dropAllTables();
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('secondary_phone')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->string('payment_method')->nullable();
            $table->unsignedTinyInteger('payment_status')->default(1);
            $table->unsignedTinyInteger('status')->default(2);
            $table->string('transaction_id')->nullable();
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('payable_amount', 12, 2)->default(0);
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
            ['id' => 1, 'name' => 'Card Customer', 'phone' => '+8801711223344'],
            ['id' => 2, 'name' => 'Other Customer', 'phone' => '+8801999000000'],
        ]);
        DB::table('orders')->insert([
            // Paid by card, recorded.
            ['id' => 2072, 'invoice_number' => 'ORD-2072', 'contact_id' => 1, 'payment_method' => 'online', 'payment_status' => 3, 'status' => 4,
                'transaction_id' => 'TRAN2072', 'grand_total' => 5169, 'payable_amount' => 5169, 'recipient_phone' => null, 'created_at' => '2026-12-09 07:26:15'],
            // Same customer, never paid: no payment record at all.
            ['id' => 2071, 'invoice_number' => 'ORD-2071', 'contact_id' => 1, 'payment_method' => 'online', 'payment_status' => 1, 'status' => 2,
                'transaction_id' => 'TRAN2071', 'grand_total' => 5169, 'payable_amount' => 0, 'recipient_phone' => null, 'created_at' => '2026-12-09 07:12:12'],
            // Another customer's order, delivered to the first customer's number.
            ['id' => 2060, 'invoice_number' => 'ORD-2060', 'contact_id' => 2, 'payment_method' => 'online', 'payment_status' => 1, 'status' => 2,
                'transaction_id' => 'TRAN2060', 'grand_total' => 800, 'payable_amount' => 0, 'recipient_phone' => '01711223344', 'created_at' => '2026-12-06 10:00:00'],
            // Cash on delivery: never part of an SSLCommerz search.
            ['id' => 2050, 'invoice_number' => 'ORD-2050', 'contact_id' => 1, 'payment_method' => 'cod', 'payment_status' => 0, 'status' => 2,
                'transaction_id' => null, 'grand_total' => 300, 'payable_amount' => 0, 'recipient_phone' => null, 'created_at' => '2026-12-05 10:00:00'],
        ]);

        OrderPaymentHistory::create([
            'order_id' => 2072,
            'payment_method' => 'online',
            'amount' => 5169,
            'transaction_id' => 'TRAN2072',
            'status' => 3,
            'gateway_response' => [
                'tran_id' => 'TRAN2072',
                'val_id' => '2512091339575PrRkJn8KDGmMtQ',
                'amount' => '5169.00',
                'card_type' => 'VISA-Mutual Trust Bank Limited',
                'card_no' => '432149XXXXXX2863',
                'bank_tran_id' => '25120913272208iK9yQJuX9996',
                'tran_date' => '2026-12-09 13:27:22',
            ],
        ]);
        // The order's "initiated" record, written when it was placed.
        OrderPaymentHistory::create(['order_id' => 2071, 'payment_method' => 'online', 'amount' => 5169, 'transaction_id' => 'TRAN2071', 'status' => 1]);
    }

    private function search(string $query): array
    {
        return app(SslCommerzPaymentSearchService::class)->search($query);
    }

    public function test_a_phone_number_lists_every_online_order_of_that_customer(): void
    {
        $result = $this->search('01711-223344');

        $this->assertSame('phone', $result['query_type']);
        $this->assertSame(['ORD-2072', 'ORD-2071', 'ORD-2060'], array_column($result['results'], 'invoice_number'));

        [$paid, $unpaid, $delivered] = $result['results'];
        $this->assertSame('Successful', $paid['payment_status']);
        $this->assertSame(5169.0, $paid['paid_amount']);
        $this->assertSame('••••2863', $paid['account']);
        $this->assertSame('••••9996', $paid['bank_tran_id']);
        $this->assertSame('9 Dec 2026, 1:27:22 PM', $paid['date']);

        $this->assertSame('Initiated', $unpaid['payment_status']);
        $this->assertNull($unpaid['paid_amount']);
        // Stored in the app's timezone, shown in Bangladesh time.
        $this->assertSame(
            Carbon::parse('2026-12-09 07:12:12')->timezone('Asia/Dhaka')->format('j M Y, g:i:s A'),
            $unpaid['date'],
        );

        $this->assertSame('Other Customer', $delivered['customer_name']);

        $json = json_encode($result);
        $this->assertStringNotContainsString('432149', $json);
        $this->assertStringNotContainsString('08iK9yQJuX9996', $json);
    }

    public function test_the_country_code_form_is_the_same_number(): void
    {
        $this->assertCount(3, $this->search('+8801711223344')['results']);
    }

    public function test_four_digits_match_the_end_of_a_recorded_card(): void
    {
        $result = $this->search('2863');

        $this->assertSame('last4', $result['query_type']);
        $this->assertSame(['ORD-2072'], array_column($result['results'], 'invoice_number'));
        $this->assertSame([], $this->search('1111')['results']);
    }

    public function test_an_id_finds_recorded_payments_and_unpaid_orders(): void
    {
        $this->assertSame(['ORD-2072'], array_column($this->search('25120913272208iK9yQJuX9996')['results'], 'invoice_number'));
        $this->assertSame(['ORD-2072'], array_column($this->search('2512091339575PrRkJn8KDGmMtQ')['results'], 'invoice_number'));
        $this->assertSame(['ORD-2072'], array_column($this->search('TRAN2072')['results'], 'invoice_number'));

        $unpaid = $this->search('TRAN2071');
        $this->assertSame('id', $unpaid['query_type']);
        $this->assertSame(['ORD-2071'], array_column($unpaid['results'], 'invoice_number'));
        $this->assertSame('Initiated', $unpaid['results'][0]['payment_status']);
    }

    public function test_anything_else_is_rejected(): void
    {
        $this->expectException(GeneralException::class);
        $this->search('12');
    }
}
