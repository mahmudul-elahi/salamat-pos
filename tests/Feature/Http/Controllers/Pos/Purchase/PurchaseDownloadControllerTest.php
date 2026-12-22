<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Purchase;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Pos\Purchase\Purchase;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseDownloadControllerTest extends TestCase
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

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('product_image')->nullable();
            $table->integer('warranty_day')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->string('value');
            $table->timestamps();
        });

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id');
            $table->date('date');
            $table->string('full_invoice_number');
            $table->decimal('grand_total', 12);
            $table->string('status');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->integer('quantity');
            $table->decimal('unit_price', 12);
            $table->string('serial_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->decimal('amount', 12);
            $table->timestamps();
        });
    }

    public function test_purchase_details_still_name_a_product_that_was_deleted_later(): void
    {
        $purchase = $this->purchaseOfADeletedProduct();

        $this->getJson(route('purchase_details.download', $purchase))
            ->assertOk()
            ->assertJsonPath('items.0.product_name', 'Oraimo SpaceBuds 2')
            ->assertJsonPath('items.0.attributes', ['Magenta']);
    }

    private function purchaseOfADeletedProduct(): Purchase
    {
        DB::table('products')->insert(['id' => 1, 'product_name' => 'Oraimo SpaceBuds 2', 'deleted_at' => now()]);
        DB::table('product_variants')->insert(['id' => 10, 'product_id' => 1, 'deleted_at' => now()]);
        DB::table('attribute_values')->insert(['id' => 100, 'value' => 'Magenta']);
        DB::table('variant_attribute_values')->insert(['product_variant_id' => 10, 'attribute_value_id' => 100]);
        DB::table('contacts')->insert(['id' => 1, 'name' => 'Oraimo Distributor']);
        DB::table('purchases')->insert([
            'id' => 1, 'contact_id' => 1, 'tenant_id' => 7, 'date' => '2026-12-20',
            'full_invoice_number' => 'PP-001879', 'grand_total' => 4465, 'status' => 'due',
        ]);
        DB::table('purchase_items')->insert([
            'purchase_id' => 1, 'product_id' => 1, 'product_variant_id' => 10,
            'quantity' => 1, 'unit_price' => 4465, 'serial_number' => 'K82656101605714',
        ]);

        return Purchase::query()->findOrFail(1);
    }
}
