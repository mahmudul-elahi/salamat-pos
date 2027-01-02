<?php

declare(strict_types=1);

namespace Tests\Feature\Filters\Pos\Report;

use App\Filters\Pos\Report\ProfitLossFilter;
use App\Filters\Pos\Report\PurchaseReportFilter;
use App\Filters\Pos\Report\SalesReportFilter;
use App\Http\Controllers\Pos\Report\PurchaseReportController;
use App\Http\Controllers\Pos\Report\PurchaseReturnReportController;
use App\Http\Controllers\Pos\Report\SaleReturnReportController;
use App\Http\Controllers\Pos\Report\SalesReportController;
use App\Models\Pos\ProfitLoss\ProfitLossSummary;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\PurchaseReturn\PurchaseReturn;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });
        DB::table('contacts')->insert([['id' => 1, 'name' => 'Rahim'], ['id' => 2, 'name' => 'Karim']]);

        Schema::create('profit_loss_summaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->decimal('amount', 15, 2);
        });

        foreach (['sale', 'purchase', 'sale_return', 'purchase_return'] as $name) {
            Schema::create("{$name}s", function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contact_id');
                $table->unsignedBigInteger('tenant_id');
                $table->string('full_invoice_number');
                $table->decimal('grand_total', 15, 2)->default(0);
                $table->decimal('shipping_cost', 15, 2)->default(0);
                $table->softDeletes();
            });
            Schema::create("{$name}_items", function (Blueprint $table) use ($name) {
                $table->id();
                $table->unsignedBigInteger("{$name}_id");
                $table->integer('quantity');
                $table->softDeletes();
            });
            DB::table("{$name}s")->insert([
                ['id' => 1, 'contact_id' => 1, 'tenant_id' => 6, 'full_invoice_number' => 'INV-1'],
                ['id' => 2, 'contact_id' => 1, 'tenant_id' => 7, 'full_invoice_number' => 'INV-2'],
                ['id' => 3, 'contact_id' => 2, 'tenant_id' => 6, 'full_invoice_number' => 'INV-3'],
            ]);
            DB::table("{$name}_items")->insert([
                ["{$name}_id" => 1, 'quantity' => 1, 'deleted_at' => null],
                ["{$name}_id" => 1, 'quantity' => 1, 'deleted_at' => now()],
            ]);
        }
    }

    public function test_profit_and_loss_counts_every_selected_branch(): void
    {
        DB::table('profit_loss_summaries')->insert([['tenant_id' => 5], ['tenant_id' => 6], ['tenant_id' => 7]]);
        request()->merge(['warehouse' => '6,7']);

        $branches = (new ProfitLossFilter)->apply(ProfitLossSummary::query())->orderBy('id')->pluck('tenant_id')->all();

        $this->assertSame([6, 7], array_map(intval(...), $branches));
    }

    /**
     * @param  class-string  $model
     * @param  class-string  $filter
     */
    #[DataProvider('reports')]
    public function test_search_finds_the_contact_within_the_selected_branch(string $model, string $filter): void
    {
        request()->merge(['warehouse' => '6', 'search' => 'rahim']);

        $invoices = (new $filter)->apply($model::query())->pluck('full_invoice_number')->all();

        $this->assertSame(['INV-1'], $invoices);
    }

    /**
     * @param  class-string  $controller
     */
    #[DataProvider('controllers')]
    public function test_removed_items_are_left_out_of_the_item_total(string $controller): void
    {
        request()->merge(['search' => 'INV-9']);
        $this->assertSame(0, (int) app($controller)->index(request())->getData(true)['grand_total']['total_item']);

        request()->replace(['search' => 'INV-1', 'per_page' => 1, 'page' => 2]);
        $this->assertSame(1, (int) app($controller)->index(request())->getData(true)['grand_total']['total_item']);
    }

    /**
     * @return array<string, array{class-string, class-string}>
     */
    public static function reports(): array
    {
        return [
            'sale' => [Sale::class, SalesReportFilter::class],
            'sale return' => [SaleReturn::class, SalesReportFilter::class],
            'purchase' => [Purchase::class, PurchaseReportFilter::class],
            'purchase return' => [PurchaseReturn::class, PurchaseReportFilter::class],
        ];
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function controllers(): array
    {
        return [
            'sale' => [SalesReportController::class],
            'sale return' => [SaleReturnReportController::class],
            'purchase' => [PurchaseReportController::class],
            'purchase return' => [PurchaseReturnReportController::class],
        ];
    }
}
