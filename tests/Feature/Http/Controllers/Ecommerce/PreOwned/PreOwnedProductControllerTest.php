<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Ecommerce\PreOwned;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Requests\PreOwned\PreOwnedRequest;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PreOwnedProductControllerTest extends TestCase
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

        foreach (['products', 'product_variants'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('slug')->nullable();
                $table->softDeletes();
            });
        }

        Schema::create('attributes', fn (Blueprint $table) => $table->id());
        Schema::create('attribute_values', fn (Blueprint $table) => $table->id());

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('serial_number')->nullable();
            $table->decimal('price', 12);
            $table->string('discount_type')->nullable();
            $table->decimal('discount_amount', 12)->default(0);
            $table->boolean('box')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['products', 'product_variants', 'attributes', 'attribute_values'] as $name) {
            DB::table($name)->insert(['id' => 1]);
        }
        DB::table('pre_owneds')->insert(['id' => 1, 'product_id' => 1, 'price' => 1000]);
    }

    #[DataProvider('discounts')]
    public function test_price_update_ignores_a_discount_that_makes_the_product_free(int $discount, int $savedDiscount): void
    {
        $this->patchJson(route('price_pre_owned_products.update', 1), [
            'price' => 1000, 'discount_type' => 'fixed', 'discount_amount' => $discount, 'box' => false,
        ])->assertOk();

        $this->assertDatabaseHas('pre_owneds', ['id' => 1, 'price' => 1000, 'discount_amount' => $savedDiscount]);
    }

    #[DataProvider('discounts')]
    public function test_product_form_ignores_a_discount_that_makes_the_product_free(int $discount, int $savedDiscount): void
    {
        Route::post('pre-owned-form', fn (PreOwnedRequest $request) => $request->validated());

        $this->postJson('pre-owned-form', [
            'product_id' => 1,
            'product_variant_id' => 1,
            'serial_number' => 'IMEI-1',
            'price' => 1000,
            'discount_type' => 'fixed',
            'discount_amount' => $discount,
            'variant_attributes' => [['attribute_id' => 1, 'attribute_value_id' => 1]],
        ])->assertOk()->assertJsonPath('discount_amount', $savedDiscount);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function discounts(): array
    {
        return [
            'the whole price' => [1000, 0],
            'part of the price' => [100, 100],
        ];
    }
}
