<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Pos\Report;

use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Services\Pos\Purchase\PurchaseService;
use App\Services\Pos\Report\ProfitLoss\ProfitLossSummaryService;
use App\Services\Pos\SaleReturn\SaleReturnService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProfitLossSummaryServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        foreach (['sales', 'sale_returns', 'purchases'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(6);
                $table->date('date');
                $table->string('full_invoice_number');
                $table->decimal('coupon_amount', 15, 2)->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        foreach (['sale_items' => 'sale_id', 'sale_return_items' => 'sale_return_id', 'purchase_items' => 'purchase_id'] as $name => $parent) {
            Schema::create($name, function (Blueprint $table) use ($name, $parent) {
                $table->id();
                $table->unsignedBigInteger($parent);
                if ($name === 'sale_return_items') {
                    $table->unsignedBigInteger('sale_id')->nullable();
                }
                $table->unsignedBigInteger('product_id')->default(1);
                $table->unsignedBigInteger('product_variant_id')->nullable();
                $table->integer('quantity')->default(1);
                $table->decimal('unit_price', 15, 2);
                $table->string('serial_number');
                $table->string('sale_type')->default('regular');
                $table->string('discount_type')->nullable();
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('profit_loss_summaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->date('sale_date');
            $table->string('full_invoice_number')->nullable();
            foreach (['quantity', 'sale_unit_price', 'purchase_unit_price', 'discount_amount', 'total_sale_price', 'total_purchase_price', 'profit_loss'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->string('discount_type')->nullable();
            $table->timestamps();
        });
    }

    public function test_an_item_removed_from_a_sale_is_not_counted(): void
    {
        $this->purchase(1, ['A' => 700, 'B' => 100]);
        $this->sale(1, '2026-12-05', ['A' => 1000, 'B' => 500]);
        DB::table('sale_items')->where('serial_number', 'B')->update(['deleted_at' => now()]);

        $this->service()->recalculate(1);

        $this->assertSame([['PS-1', '2026-12-05', 300.0]], $this->rows());
    }

    public function test_a_removed_earlier_sale_does_not_shift_the_cost_to_the_next_purchase(): void
    {
        $this->purchase(1, ['A' => 700]);
        $this->purchase(2, ['A' => 900]);
        $this->sale(1, '2026-12-01', ['A' => 1000]);
        DB::table('sale_items')->update(['deleted_at' => now()]);
        $this->sale(2, '2026-12-05', ['A' => 1000]);

        $this->service()->recalculate(2);

        $this->assertSame([['PS-2', '2026-12-05', 300.0]], $this->rows());
    }

    public function test_a_return_takes_back_the_profit_on_the_day_it_came_back(): void
    {
        $this->purchase(1, ['A' => 700]);
        $this->sale(1, '2026-11-20', ['A' => 1000]);
        $this->saleReturn(1, '2026-12-03', 1, ['A' => 1000]);

        $this->service()->recalculate(1);

        $this->assertSame([['PS-1', '2026-11-20', 300.0], ['SR-1', '2026-12-03', -300.0]], $this->rows());
        $this->assertSame(0.0, (float) DB::table('profit_loss_summaries')->sum('total_purchase_price'));
    }

    public function test_the_return_of_an_item_no_longer_on_the_sale_is_not_deducted(): void
    {
        $this->purchase(1, ['A' => 700, 'B' => 700]);
        $this->sale(1, '2026-12-01', ['A' => 1000]);
        $this->saleReturn(1, '2026-12-03', 1, ['B' => 1000]);

        $this->service()->recalculate(1);

        $this->assertSame([['PS-1', '2026-12-01', 300.0]], $this->rows());
    }

    public function test_saving_and_deleting_a_return_leaves_the_original_sale_row_alone(): void
    {
        $this->purchase(1, ['A' => 700]);
        $this->sale(1, '2026-11-20', ['A' => 1000]);
        $this->service()->recalculate(1);
        DB::table('purchase_items')->update(['unit_price' => 600]);
        $this->saleReturn(1, '2026-12-03', 1, ['A' => 1000]);

        $returns = app(SaleReturnService::class)->setModel(SaleReturn::query()->findOrFail(1));
        $returns->recalculateProfitLoss();
        $this->assertSame([['PS-1', '2026-11-20', 300.0], ['SR-1', '2026-12-03', -400.0]], $this->rows());

        $previousSaleIds = $returns->returnedSaleIds();
        $returns->itemsDelete()->saleReturnDelete()->recalculateProfitLoss($previousSaleIds);
        $this->assertSame([['PS-1', '2026-11-20', 300.0]], $this->rows());
    }

    public function test_a_corrected_purchase_price_reaches_only_the_sales_it_affects(): void
    {
        $this->purchase(1, ['00123' => 0, 'B' => 700]);
        $this->sale(1, '2026-12-01', ['00123' => 1000]);
        $this->sale(2, '2026-12-02', ['B' => 1000]);
        $this->service()->recalculate(1);
        $this->service()->recalculate(2);
        DB::table('profit_loss_summaries')->where('sale_id', 2)->update(['profit_loss' => 1]);

        $purchases = app(PurchaseService::class)->setModel(Purchase::query()->findOrFail(1));
        $previousPrices = $purchases->serialPrices();
        DB::table('purchase_items')->where('serial_number', '00123')->update(['unit_price' => 800]);
        $purchases->recalculateProfitLossForChangedPrices($previousPrices);

        $this->assertSame([['PS-1', '2026-12-01', 200.0], ['PS-2', '2026-12-02', 1.0]], $this->rows());
    }

    public function test_a_period_is_recalculated_without_changing_earlier_months(): void
    {
        $this->periodFixture();

        $this->artisan('profit-loss:rebuild', ['--from' => '2026-12-01', '--to' => '2026-12-31'])->assertSuccessful();

        $expected = [['PS-1', '2026-11-20', 999.0], ['PS-2', '2026-12-31', 400.0], ['SR-1', '2026-12-03', -300.0]];
        $this->assertSame($expected, $this->rows());

        $this->artisan('profit-loss:rebuild', ['--from' => '2026-12-01', '--to' => '2026-12-31'])->assertSuccessful();
        $this->assertSame($expected, $this->rows());
    }

    public function test_a_dry_run_gives_the_same_totals_and_saves_nothing(): void
    {
        $this->periodFixture();
        $stored = $this->rows();

        $preview = $this->service()->recalculatePeriod('2026-12-01', '2026-12-31', dryRun: true);

        $this->assertSame($stored, $this->rows());
        $this->assertSame(100.0, $preview['after']['profit']);
        $this->assertSame($preview, $this->service()->recalculatePeriod('2026-12-01', '2026-12-31'));
    }

    public function test_an_incomplete_period_is_refused(): void
    {
        $this->periodFixture();
        $stored = $this->rows();

        $this->artisan('profit-loss:rebuild', ['--from' => '2026-12-01'])->assertFailed();
        $this->artisan('profit-loss:rebuild', ['--full' => true, '--dry-run' => true])->assertFailed();

        $this->assertSame($stored, $this->rows());
    }

    /**
     * A November sale returned in December, a stale December sale and a deleted December sale.
     */
    private function periodFixture(): void
    {
        $this->purchase(1, ['A' => 700, 'B' => 600, 'C' => 500]);
        $this->sale(1, '2026-11-20', ['A' => 1000]);
        $this->sale(2, '2026-12-31', ['B' => 1000]);
        $this->sale(3, '2026-12-10', ['C' => 1000]);
        foreach ([1, 2, 3] as $saleId) {
            $this->service()->recalculate($saleId);
        }
        DB::table('profit_loss_summaries')->update(['profit_loss' => 999]);
        DB::table('sales')->where('id', 3)->update(['deleted_at' => now()]);
        $this->saleReturn(1, '2026-12-03', 1, ['A' => 1000]);
    }

    private function service(): ProfitLossSummaryService
    {
        return app(ProfitLossSummaryService::class);
    }

    /**
     * @param  array<int|string, int>  $prices
     */
    private function purchase(int $id, array $prices): void
    {
        DB::table('purchases')->insert(['id' => $id, 'date' => '2026-11-01', 'full_invoice_number' => "PP-{$id}"]);
        $this->items('purchase_items', ['purchase_id' => $id], $prices);
    }

    /**
     * @param  array<int|string, int>  $prices
     */
    private function sale(int $id, string $date, array $prices): void
    {
        DB::table('sales')->insert(['id' => $id, 'date' => $date, 'full_invoice_number' => "PS-{$id}"]);
        $this->items('sale_items', ['sale_id' => $id], $prices);
    }

    /**
     * @param  array<int|string, int>  $prices
     */
    private function saleReturn(int $id, string $date, int $saleId, array $prices): void
    {
        DB::table('sale_returns')->insert(['id' => $id, 'date' => $date, 'full_invoice_number' => "SR-{$id}"]);
        $this->items('sale_return_items', ['sale_return_id' => $id, 'sale_id' => $saleId], $prices);
    }

    /**
     * @param  array<string, int>  $parent
     * @param  array<int|string, int>  $prices
     */
    private function items(string $table, array $parent, array $prices): void
    {
        foreach ($prices as $serial => $price) {
            DB::table($table)->insert([...$parent, 'serial_number' => (string) $serial, 'unit_price' => $price]);
        }
    }

    /**
     * @return list<array{string, string, float}>
     */
    private function rows(): array
    {
        return DB::table('profit_loss_summaries')
            ->orderBy('full_invoice_number')
            ->get()
            ->map(fn ($row) => [$row->full_invoice_number, substr($row->sale_date, 0, 10), (float) $row->profit_loss])
            ->all();
    }
}
