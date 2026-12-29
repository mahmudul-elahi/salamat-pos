<?php

namespace Tests\Feature\Services\Pos\Dashboard;

use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\PurchaseReturn\PurchaseReturn;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Services\Pos\Dashboard\DashboardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    private const int THIS_WEEK = 2;

    private const int THIS_YEAR = 6;

    private const int ALL_TIME = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->decimal('grand_total', 15, 2);
            $table->softDeletes();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('model_type');
            $table->decimal('amount', 15, 2);
        });

        $this->travelTo('2026-03-18 10:00:00');
    }

    public function test_yearly_chart_adds_up_every_sale_of_a_month_and_fills_empty_months_with_zero(): void
    {
        $this->createSale('2026-01-05', 100.25);
        $this->createSale('2026-01-05', 50.50);
        $this->createSale('2026-01-31', 10);
        $this->createSale('2026-03-01', 7);
        $this->createSale('2025-01-05', 999);

        $months = app(DashboardService::class)->manipulateSaleOverviewChart(self::THIS_YEAR);

        $this->assertCount(12, $months);
        $this->assertEqualsWithDelta(160.75, $months['Jan']['sales'], 0.001);
        $this->assertSame(0, $months['Feb']['sales']);
        $this->assertEqualsWithDelta(7, $months['Mar']['sales'], 0.001);
    }

    public function test_weekly_chart_keeps_each_day_separate(): void
    {
        $this->createSale('2026-03-17', 20);
        $this->createSale('2026-03-19', 30);
        $this->createSale('2026-03-15', 999);

        $days = app(DashboardService::class)->manipulateSaleOverviewChart(self::THIS_WEEK);

        $this->assertSame(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], array_keys($days));
        $this->assertEqualsWithDelta(20, $days['Tue']['sales'], 0.001);
        $this->assertEqualsWithDelta(30, $days['Thu']['sales'], 0.001);
        $this->assertSame(0, $days['Sun']['sales']);
    }

    public function test_all_time_chart_has_one_total_per_year(): void
    {
        $this->createSale('2025-06-01', 40);
        $this->createSale('2025-12-31', 2);
        $this->createSale('2026-01-01', 5);

        $years = app(DashboardService::class)->manipulateSaleOverviewChart(self::ALL_TIME);

        $this->assertSame([2025, 2026], $years->keys()->all());
        $this->assertEqualsWithDelta(42, $years[2025]['sales'], 0.001);
        $this->assertEqualsWithDelta(5, $years[2026]['sales'], 0.001);
    }

    public function test_deleted_sales_are_left_out(): void
    {
        $this->createSale('2026-02-10', 80);
        $this->createSale('2026-02-10', 500, deletedAt: '2026-02-11 09:00:00');

        $months = app(DashboardService::class)->manipulateSaleOverviewChart(self::THIS_YEAR);

        $this->assertEqualsWithDelta(80, $months['Feb']['sales'], 0.001);
    }

    public function test_payments_are_split_into_received_and_sent(): void
    {
        foreach ([Sale::class => 1000, PurchaseReturn::class => 200, Purchase::class => 30, SaleReturn::class => 4] as $modelType => $amount) {
            DB::table('transactions')->insert(['date' => '2026-03-02', 'model_type' => $modelType, 'amount' => $amount]);
        }
        $service = app(DashboardService::class);

        $received = $service->receivedPayment(self::THIS_YEAR);
        $sent = $service->sentPayment(self::THIS_YEAR);

        $this->assertEqualsWithDelta(1200, $received['Mar']['received_payment'], 0.001);
        $this->assertEqualsWithDelta(34, $sent['Mar']['sent_payment'], 0.001);
    }

    private function createSale(string $date, float $grandTotal, ?string $deletedAt = null): void
    {
        DB::table('sales')->insert(['date' => $date, 'grand_total' => $grandTotal, 'deleted_at' => $deletedAt]);
    }
}
