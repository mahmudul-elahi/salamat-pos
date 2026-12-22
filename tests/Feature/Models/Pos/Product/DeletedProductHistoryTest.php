<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Pos\Product;

use App\Models\Ecommerce\Order\OrderList;
use App\Models\Ecommerce\ProductVerify\ProductVerify;
use App\Models\Ecommerce\Warranty\WarrantyClaim;
use App\Models\Pos\DamageProduct\DamageProductItem;
use App\Models\Pos\OrderConfirmation\OrderConfirmationItem;
use App\Models\Pos\Product\ProductSerial;
use App\Models\Pos\Product\ProductVariant;
use App\Models\Pos\ProfitLoss\ProfitLossSummary;
use App\Models\Pos\PurchaseReturn\PurchaseReturnItem;
use App\Models\Pos\Sale\SaleItem;
use App\Models\Pos\SaleReturn\SaleReturnItem;
use App\Models\Pos\StockTransfer\StockTransferItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Records made while a product was sold must keep naming it after the product is deleted.
 */
class DeletedProductHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('products')->insert(['id' => 1, 'product_name' => 'Oraimo SpaceBuds 2', 'deleted_at' => now()]);
        DB::table('product_variants')->insert(['id' => 10, 'product_id' => 1, 'sku' => 'SI-MAGENTA', 'deleted_at' => now()]);
    }

    /**
     * @param  class-string<Model>  $record
     */
    #[DataProvider('recordsNamingAProduct')]
    public function test_record_still_names_its_deleted_product(string $record): void
    {
        $this->assertSame('Oraimo SpaceBuds 2', $this->recordOf($record)->product?->product_name);
    }

    /**
     * @return array<string, array{class-string<Model>}>
     */
    public static function recordsNamingAProduct(): array
    {
        return [
            'sale' => [SaleItem::class],
            'sale return' => [SaleReturnItem::class],
            'purchase return' => [PurchaseReturnItem::class],
            'stock transfer' => [StockTransferItem::class],
            'damaged product' => [DamageProductItem::class],
            'profit and loss' => [ProfitLossSummary::class],
            'order confirmation' => [OrderConfirmationItem::class],
            'online order' => [OrderList::class],
            'warranty claim' => [WarrantyClaim::class],
            'product verification' => [ProductVerify::class],
            'serial' => [ProductSerial::class],
            'variant' => [ProductVariant::class],
        ];
    }

    /**
     * @param  class-string<Model>  $record
     */
    #[DataProvider('recordsNamingAVariant')]
    public function test_record_still_names_its_deleted_variant(string $record, string $relation): void
    {
        $this->assertSame('SI-MAGENTA', $this->recordOf($record)->{$relation}?->sku);
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    public static function recordsNamingAVariant(): array
    {
        return [
            'sale' => [SaleItem::class, 'productVariant'],
            'sale return' => [SaleReturnItem::class, 'productVariant'],
            'purchase return' => [PurchaseReturnItem::class, 'productVariant'],
            'stock transfer' => [StockTransferItem::class, 'productVariant'],
            'damaged product' => [DamageProductItem::class, 'productVariant'],
            'profit and loss' => [ProfitLossSummary::class, 'productVariant'],
            'order confirmation' => [OrderConfirmationItem::class, 'variant'],
            'online order' => [OrderList::class, 'variant'],
            'warranty claim' => [WarrantyClaim::class, 'productVariant'],
            'serial' => [ProductSerial::class, 'variant'],
        ];
    }

    /**
     * @param  class-string<Model>  $record
     */
    private function recordOf(string $record): Model
    {
        return (new $record)->forceFill(['product_id' => 1, 'product_variant_id' => 10]);
    }
}
