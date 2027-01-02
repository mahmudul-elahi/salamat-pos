<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Customer;

use App\Http\Controllers\Pos\Customer\CustomerPaymentController;
use App\Http\Controllers\Pos\Report\SalesReportController;
use App\Http\Controllers\Pos\Sale\SaleDownloadController;
use App\Models\Pos\Sale\Sale;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeliveryChargePaymentTest extends TestCase
{
    private const int TENANT_ID = 7;

    private const int CONTACT_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('address')->nullable();
            $table->date('date');
            $table->string('full_invoice_number');
            foreach (['shipping_cost', 'grand_total', 'coupon_amount', 'order_tax', 'additional_charge'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->string('additional_charge_name')->nullable();
            $table->string('status')->default('due');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->integer('quantity');
            $table->softDeletes();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->integer('invoice_number');
            $table->string('full_invoice_number');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->decimal('amount', 15, 2);
            $table->unsignedBigInteger('payment_method_id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->integer('invoice_number');
            $table->string('full_invoice_number');
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('debit', 15, 2);
            $table->decimal('credit', 15, 2);
            $table->string('type');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('ledger_id');
            $table->unsignedBigInteger('transaction_id');
        });

        Schema::create('advance_credits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('contact_id');
            $table->date('date');
            $table->string('type');
            $table->decimal('amount', 15, 2);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        foreach (['contacts', 'payment_methods', 'tenants', 'users'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('logo')->nullable();
                $table->string('profile_picture')->nullable();
                $table->string('profile_photo')->nullable();
                $table->softDeletes();
            });
        }
    }

    public function test_a_payment_with_the_delivery_charge_clears_the_invoice(): void
    {
        $this->sale(1, total: 5099, shipping: 70);

        $this->pay(5169);

        $this->assertSame([1 => 5169.0], $this->paid());
        $this->assertSame(0.0, $this->advance());
        $this->assertSame('paid', $this->saleStatus(1));
        $this->assertSame([5169.0, 0.0], $this->invoice(1));
    }

    public function test_money_above_the_delivery_charge_is_still_an_advance(): void
    {
        $this->sale(1, total: 5099, shipping: 70);

        $this->pay(5269);

        $this->assertSame([1 => 5169.0], $this->paid());
        $this->assertSame(100.0, $this->advance());
    }

    public function test_every_product_is_paid_before_any_delivery_charge(): void
    {
        $this->sale(1, total: 1000, shipping: 100);
        $this->sale(2, total: 1000, shipping: 100);

        $this->pay(2050);

        $this->assertSame([1 => 1050.0, 2 => 1000.0], $this->paid());
        $this->assertSame(['paid', 'paid'], [$this->saleStatus(1), $this->saleStatus(2)]);
    }

    public function test_paying_only_the_product_still_marks_the_sale_paid(): void
    {
        $this->sale(1, total: 5099, shipping: 70);

        $this->pay(5099);

        $this->assertSame('paid', $this->saleStatus(1));
        $this->assertSame([5169.0, 70.0], $this->invoice(1));
    }

    public function test_an_earlier_advance_is_used_up_first(): void
    {
        $this->sale(1, total: 1000, shipping: 70);
        DB::table('advance_credits')->insert(['tenant_id' => self::TENANT_ID, 'contact_id' => self::CONTACT_ID, 'date' => '2027-01-01', 'type' => 'receivable', 'amount' => 70]);

        $this->pay(1000);

        $this->assertSame([1 => 1070.0], $this->paid());
        $this->assertSame(0.0, $this->advance());
    }

    public function test_the_invoice_takes_the_coupon_off_once(): void
    {
        $this->sale(1, total: 2650, shipping: 70, coupon: 200);

        $this->assertSame([2720.0, 2720.0], $this->invoice(1));
    }

    public function test_delivery_money_does_not_lower_the_due_of_other_sales_in_the_report(): void
    {
        $this->sale(1, total: 5099, shipping: 70);
        $this->pay(5169);
        $this->sale(2, total: 1000, shipping: 70);

        $report = app(SalesReportController::class)->index(request())->getData(true);

        $this->assertSame([1000.0, 0.0], array_map(floatval(...), array_column($report['data'], 'due_amount')));
        $this->assertSame(1000.0, (float) $report['grand_total']['due_amount']);
    }

    private function sale(int $id, int $total, int $shipping, int $coupon = 0): void
    {
        DB::table('sales')->insert([
            'id' => $id,
            'contact_id' => self::CONTACT_ID,
            'tenant_id' => self::TENANT_ID,
            'date' => '2027-01-02',
            'full_invoice_number' => "PS-{$id}",
            'grand_total' => $total,
            'shipping_cost' => $shipping,
            'coupon_amount' => $coupon,
        ]);
    }

    private function pay(int $amount): void
    {
        app(CustomerPaymentController::class)->applyCustomerPayment([
            'contact_id' => self::CONTACT_ID,
            'tenant_id' => self::TENANT_ID,
            'amount' => $amount,
            'payment_method_id' => 17,
            'date' => '2027-01-02',
            'note' => null,
        ]);
    }

    /**
     * @return array<int, float>
     */
    private function paid(): array
    {
        return DB::table('transactions')->orderBy('model_id')->pluck('amount', 'model_id')->map(fn ($amount) => (float) $amount)->all();
    }

    private function advance(): float
    {
        return (float) DB::table('advance_credits')->sum('amount');
    }

    private function saleStatus(int $saleId): string
    {
        return DB::table('sales')->where('id', $saleId)->value('status');
    }

    /**
     * @return array{float, float} the total and the due printed on the invoice
     */
    private function invoice(int $saleId): array
    {
        $sale = Sale::query()->findOrFail($saleId);
        $sale->contact_id = null;
        $invoice = app(SaleDownloadController::class)->invoiceData($sale)->getData(true);

        return [(float) $invoice['sale']['grand_total'], (float) $invoice['due_amount']];
    }
}
