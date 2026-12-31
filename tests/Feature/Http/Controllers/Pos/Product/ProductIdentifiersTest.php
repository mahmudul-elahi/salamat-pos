<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Product;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The barcode (GTIN) and part number (MPN) of each variant, saved with the product form.
 */
class ProductIdentifiersTest extends TestCase
{
    private const string BARCODE = '0194253401230';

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
        $this->buildSchema();

        DB::table('brands')->insert(['id' => 1, 'slug' => 'apple']);
        DB::table('categories')->insert(['id' => 1, 'slug' => 'phones']);
        DB::table('attributes')->insert(['id' => 1, 'name' => 'Color']);
        DB::table('attribute_values')->insert([['id' => 1, 'attribute_id' => 1, 'value' => 'Black'], ['id' => 2, 'attribute_id' => 1, 'value' => 'White']]);
        DB::table('products')->insert(['id' => 1, 'product_name' => 'iPhone 13', 'slug' => 'iphone-13', 'brand_id' => 1, 'category_id' => 1]);
        DB::table('product_variants')->insert(['id' => 1, 'product_id' => 1, 'sku' => 'SI-1', 'gtin' => self::BARCODE, 'mpn' => 'OLD/A']);
        DB::table('variant_attribute_values')->insert(['product_variant_id' => 1, 'attribute_value_id' => 1]);
    }

    public function test_it_saves_the_barcode_without_spaces_and_keeps_its_leading_zero(): void
    {
        $this->saveProduct([
            $this->variant(1, ['gtin' => '0194253 401230', 'mpn' => 'MTP03ZP/A']),
            $this->variant(2, ['gtin' => '4006381333931', 'mpn' => '']),
        ])->assertOk();

        $this->assertDatabaseHas('product_variants', ['id' => 1, 'gtin' => self::BARCODE, 'mpn' => 'MTP03ZP/A']);
        $this->assertDatabaseHas('product_variants', ['id' => 2, 'gtin' => '4006381333931', 'mpn' => null]);
    }

    public function test_a_form_that_does_not_send_them_keeps_the_saved_values(): void
    {
        $this->saveProduct([$this->variant(1)])->assertOk();

        $this->assertDatabaseHas('product_variants', ['id' => 1, 'gtin' => self::BARCODE, 'mpn' => 'OLD/A']);
    }

    public function test_empty_fields_clear_them(): void
    {
        $this->saveProduct([$this->variant(1, ['gtin' => '', 'mpn' => ''])])->assertOk();

        $this->assertDatabaseHas('product_variants', ['id' => 1, 'gtin' => null, 'mpn' => null]);
    }

    #[DataProvider('invalidBarcodes')]
    public function test_it_returns_422_for_an_invalid_barcode(string $barcode): void
    {
        $this->saveProduct([$this->variant(1, ['gtin' => $barcode])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['variants.0.gtin']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBarcodes(): array
    {
        return [
            'wrong check digit' => ['0194253401234'],
            'too short' => ['12345'],
            'letters' => ['SI-228821005'],
        ];
    }

    public function test_it_ignores_a_discount_that_makes_the_variant_free(): void
    {
        $this->saveProduct([
            [...$this->variant(1), 'discount_fixed' => 1000],
            [...$this->variant(2), 'discount_fixed' => 100],
        ])->assertOk();

        $this->assertDatabaseHas('variant_prices', ['product_variant_id' => 1, 'max_retail_price' => 1000, 'discount_fixed' => 0]);
        $this->assertDatabaseHas('variant_prices', ['product_variant_id' => 2, 'max_retail_price' => 1000, 'discount_fixed' => 100]);
    }

    public function test_it_returns_422_when_two_variants_have_the_same_barcode(): void
    {
        $this->saveProduct([
            $this->variant(1, ['gtin' => self::BARCODE]),
            $this->variant(2, ['gtin' => self::BARCODE]),
        ])->assertUnprocessable()->assertJsonValidationErrors(['variants.1.gtin']);
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     */
    private function saveProduct(array $variants): TestResponse
    {
        return $this->putJson(route('products.update', 1), [
            'name' => 'iPhone 13',
            'brand_id' => 1,
            'category_id' => 1,
            'attributes' => [['attribute_id' => 1, 'attribute_value_id' => 1]],
            'variants' => $variants,
            'color_images' => [['color_id' => 1]],
        ]);
    }

    /**
     * @param  array<string, string>  $identifiers
     * @return array<string, mixed>
     */
    private function variant(int $colorId, array $identifiers = []): array
    {
        return ['attribute_values' => [$colorId], 'sku' => "SI-{$colorId}", 'max_retail_price' => 1000, 'stock' => 1, 'selected' => 1, ...$identifiers];
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        foreach (['brands', 'categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('slug');
                $table->softDeletes();
            });
        }

        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            $table->string('value');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('slug');
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('category_id');
            foreach (['headline', 'long_description', 'short_description', 'warranty_day', 'booking_amount', 'purchase_point', 'warranty_text', 'service_warranty', 'product_image'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_id');
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->nullable();
            $table->string('gtin', 14)->nullable();
            $table->string('mpn', 70)->nullable();
            $table->boolean('stock')->default(false);
            $table->string('status')->default('1');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });

        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            foreach (['dealer_price', 'retail_price', 'max_retail_price', 'discount_percent', 'discount_fixed', 'b2b_price'] as $column) {
                $table->decimal($column, 12)->nullable();
            }
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
