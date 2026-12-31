<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Product;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Requests\Pos\Product\ProductRequest;
use App\Jobs\Website\RevalidateWebsiteJob;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Authenticate::class,
            AuthorizeMiddleware::class,
            PermissionMiddleware::class,
            EnsureUserBelongsToTenant::class,
        ]);

        Queue::fake();
        Http::fake();

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('slug');
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('status')->default('1');
            $table->integer('a_status')->default(1);
            $table->integer('booking_amount')->nullable();
            $table->boolean('is_ecommerce')->default(true);
            $table->boolean('is_refurbished')->default(false);
            $table->unsignedBigInteger('added_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->boolean('stock')->default(false);
            $table->boolean('is_prebook')->default(false);
            $table->string('status')->default('1');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->decimal('max_retail_price', 12)->nullable();
            $table->decimal('discount_percent')->nullable();
            $table->decimal('discount_fixed', 12)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->timestamps();
        });

        Schema::create('tenant_product_serials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_serial_id');
            $table->string('status');
            $table->timestamps();
        });

        DB::table('products')->insert(['id' => 1, 'product_name' => 'iPhone 13 Pro', 'slug' => 'iphone-13-pro']);
        DB::table('product_variants')->insert(['id' => 1, 'product_id' => 1]);
    }

    #[DataProvider('inStockStatuses')]
    public function test_product_with_units_in_stock_is_not_deleted(string $status): void
    {
        $this->givenSerialWithStatus('IMEI-1', $status);
        $this->givenSerialWithStatus('IMEI-2', 'sale');

        $this->deleteJson(route('products.destroy', 1))
            ->assertBadRequest()
            ->assertJsonPath('message', 'Cannot delete "iPhone 13 Pro" because it still has 1 unit(s) in stock.');

        $this->assertNotSoftDeleted('products', ['id' => 1]);
        $this->assertNotSoftDeleted('product_variants', ['id' => 1]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function inStockStatuses(): array
    {
        return [
            'purchased' => ['purchase'],
            'returned by a customer' => ['sale_return'],
        ];
    }

    public function test_deleting_a_product_without_stock_records_who_deleted_it(): void
    {
        $this->givenSerialWithStatus('IMEI-1', 'sale');
        $this->actingAs((new User)->forceFill(['id' => 42]));

        $this->deleteJson(route('products.destroy', 1))->assertOk();

        $this->assertSoftDeleted('products', ['id' => 1, 'deleted_by' => 42]);
        $this->assertSoftDeleted('product_variants', ['id' => 1]);
    }

    public function test_variant_update_rejects_an_in_stock_variant_without_a_price(): void
    {
        $this->postJson(route('products_variant.update'), [
            'id' => 1, 'stock' => true, 'max_retail_price' => 0, 'sale_price' => 0,
        ])->assertJsonValidationErrors(['max_retail_price']);

        $this->assertDatabaseEmpty('variant_prices');
    }

    public function test_variant_update_allows_an_out_of_stock_variant_without_a_price(): void
    {
        $this->postJson(route('products_variant.update'), [
            'id' => 1, 'stock' => false, 'max_retail_price' => 0, 'sale_price' => 0,
        ])->assertOk();
    }

    #[DataProvider('salePrices')]
    public function test_variant_update_sells_at_the_max_retail_price_without_a_sale_price(int|string|null $salePrice, int $discount): void
    {
        $this->postJson(route('products_variant.update'), [
            'id' => 1, 'stock' => true, 'max_retail_price' => 1000, 'sale_price' => $salePrice,
        ])->assertOk();

        $this->assertDatabaseHas('variant_prices', ['product_variant_id' => 1, 'max_retail_price' => 1000, 'discount_fixed' => $discount]);
    }

    /**
     * @return array<string, array{int|string|null, int}>
     */
    public static function salePrices(): array
    {
        return [
            'zero' => [0, 0],
            'empty' => [null, 0],
            'below the max retail price' => [900, 100],
            'above the max retail price' => [1200, 0],
        ];
    }

    public function test_variant_update_refreshes_the_website_after_the_price_is_committed(): void
    {
        $this->postJson(route('products_variant.update'), [
            'id' => 1, 'stock' => true, 'max_retail_price' => 1000, 'sale_price' => 900,
        ])->assertOk();

        Queue::assertPushed(RevalidateWebsiteJob::class, fn (RevalidateWebsiteJob $job): bool => $job->afterCommit === true
            && $job->payload === ['type' => 'product', 'slug' => 'iphone-13-pro']);
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    #[DataProvider('variantPrices')]
    public function test_product_form_requires_a_price_only_for_in_stock_variants(array $variant, bool $isValid): void
    {
        $request = ProductRequest::create('/', 'POST', ['variants' => [['selected' => 1, ...$variant]]]);
        $rules = ['variants.*.max_retail_price' => $request->rules()['variants.*.max_retail_price']];

        $this->assertSame($isValid, Validator::make($request->all(), $rules)->passes());
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function variantPrices(): array
    {
        return [
            'in stock without a price' => [['stock' => 1, 'max_retail_price' => 0], false],
            'in stock with a price' => [['stock' => 1, 'max_retail_price' => 500], true],
            'out of stock without a price' => [['stock' => 0, 'max_retail_price' => 0], true],
        ];
    }

    public function test_refurbished_badge_warns_when_the_product_is_not_sold_online(): void
    {
        DB::table('products')->where('id', 1)->update(['is_ecommerce' => false]);

        $response = $this->postJson(route('product_refurbished.update', 1))->assertOk();

        $this->assertStringContainsString('switched off for online sale', $response->json('message'));
        $this->assertDatabaseHas('products', ['id' => 1, 'is_refurbished' => true]);
    }

    public function test_marking_coming_soon_sets_expected_prices_and_pre_booking(): void
    {
        DB::table('product_variants')->where('id', 1)->update(['stock' => true]);
        DB::table('variant_prices')->insert(['product_variant_id' => 1, 'max_retail_price' => 26000, 'discount_fixed' => 1000]);

        $this->markComingSoon([
            'variants' => [['id' => 1, 'expected_price' => 25000]],
            'is_prebook' => true,
            'booking_amount' => 2000,
        ])->assertOk();

        $this->assertDatabaseHas('products', ['id' => 1, 'a_status' => 7, 'booking_amount' => 2000]);
        $this->assertDatabaseHas('product_variants', ['id' => 1, 'stock' => false, 'is_prebook' => true]);
        $this->assertDatabaseHas('variant_prices', ['product_variant_id' => 1, 'max_retail_price' => 25000, 'discount_fixed' => 0]);
    }

    public function test_coming_soon_details_can_be_changed_while_coming_soon(): void
    {
        DB::table('products')->where('id', 1)->update(['a_status' => 7]);

        $this->markComingSoon(['variants' => [['id' => 1, 'expected_price' => 24000]], 'is_prebook' => false])->assertOk();

        $this->assertDatabaseHas('variant_prices', ['product_variant_id' => 1, 'max_retail_price' => 24000]);
    }

    public function test_pre_booking_requires_booking_money(): void
    {
        $this->markComingSoon(['variants' => [['id' => 1, 'expected_price' => 25000]], 'is_prebook' => true])
            ->assertJsonValidationErrors(['booking_amount']);

        $this->assertDatabaseHas('products', ['id' => 1, 'a_status' => 1]);
    }

    public function test_coming_soon_rejects_a_variant_of_another_product(): void
    {
        DB::table('products')->insert(['id' => 2, 'product_name' => 'Galaxy S26', 'slug' => 'galaxy-s26']);
        DB::table('product_variants')->insert(['id' => 2, 'product_id' => 2]);

        $this->markComingSoon(['variants' => [['id' => 2, 'expected_price' => 25000]], 'is_prebook' => false])
            ->assertJsonValidationErrors(['variants.0.id']);
    }

    public function test_arrival_ends_pre_booking_and_puts_priced_variants_in_stock(): void
    {
        $this->givenComingSoonWithPreBooking();

        $this->postJson(route('product_status.update', 1), ['status' => 6, 'type' => 'for_arrival'])->assertOk();

        $this->assertDatabaseHas('products', ['id' => 1, 'a_status' => 6]);
        $this->assertDatabaseHas('product_variants', ['id' => 1, 'stock' => true, 'is_prebook' => false]);
        $this->assertDatabaseHas('product_variants', ['id' => 3, 'stock' => false, 'is_prebook' => false]);
    }

    public function test_removing_coming_soon_ends_pre_booking_without_adding_stock(): void
    {
        $this->givenComingSoonWithPreBooking();

        $this->postJson(route('product_status.update', 1), ['status' => 1, 'type' => 'remove_coming_soon'])->assertOk();

        $this->assertDatabaseHas('products', ['id' => 1, 'a_status' => 1]);
        $this->assertDatabaseHas('product_variants', ['id' => 1, 'stock' => false, 'is_prebook' => false]);
    }

    private function givenSerialWithStatus(string $serialNumber, string $status): void
    {
        $serialId = DB::table('product_serials')->insertGetId([
            'serial_number' => $serialNumber, 'product_id' => 1, 'product_variant_id' => 1,
        ]);
        DB::table('tenant_product_serials')->insert(['tenant_id' => 7, 'product_serial_id' => $serialId, 'status' => $status]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function markComingSoon(array $payload): TestResponse
    {
        return $this->postJson(route('product_status.update', 1), ['status' => 7, 'type' => 'coming_soon', ...$payload]);
    }

    /**
     * Product 1 is coming soon with pre-booking on: variant 1 has a price, variant 3 has none.
     */
    private function givenComingSoonWithPreBooking(): void
    {
        DB::table('products')->where('id', 1)->update(['a_status' => 7]);
        DB::table('product_variants')->where('id', 1)->update(['is_prebook' => true]);
        DB::table('product_variants')->insert(['id' => 3, 'product_id' => 1, 'is_prebook' => true]);
        DB::table('variant_prices')->insert(['product_variant_id' => 1, 'max_retail_price' => 25000, 'discount_fixed' => 0]);
    }
}
