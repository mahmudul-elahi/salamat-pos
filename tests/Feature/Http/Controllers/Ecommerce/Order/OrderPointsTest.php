<?php

namespace Tests\Feature\Http\Controllers\Ecommerce\Order;

use App\Enums\StatusEnum;
use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Ecommerce\Order\Order;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderPointsTest extends TestCase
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
        $this->actingAs(new User);

        $this->createSchema();
        DB::table('contacts')->insert(['id' => 1, 'name' => 'Customer', 'total_points' => 10]);
        DB::table('products')->insert([['id' => 1, 'purchase_point' => 50], ['id' => 2, 'purchase_point' => 30]]);
        DB::table('product_variants')->insert([['id' => 11, 'product_id' => 1], ['id' => 22, 'product_id' => 2]]);
        DB::table('orders')->insert(['id' => 1, 'contact_id' => 1, 'invoice_number' => 'ORD-1', 'status' => StatusEnum::Pending->value]);
        // Two pieces of a 50-point product, as the storefront saves them.
        DB::table('order_lists')->insert(['id' => 1, 'order_id' => 1, 'product_id' => 1, 'product_variant_id' => 11, 'product_price' => 500, 'quantity' => 2, 'purchase_point' => 100]);
    }

    public function test_a_completed_order_adds_the_points_of_each_piece_once(): void
    {
        $this->complete();

        $this->assertBalance(110);
        $this->assertDatabaseHas('point_transactions', ['order_id' => 1, 'type' => 'earn', 'points' => 100, 'balance_after' => 110]);
    }

    public function test_an_order_completed_a_second_time_adds_no_more_points(): void
    {
        $this->complete();
        Order::query()->findOrFail(1)->update(['status' => StatusEnum::OnWay->value]);
        $this->complete();

        $this->assertBalance(110);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_changing_the_quantity_or_product_of_a_line_changes_its_points(): void
    {
        $this->editLine(productId: 1, variantId: 11, quantity: 3);
        $this->assertDatabaseHas('order_lists', ['id' => 1, 'purchase_point' => 150]);

        $this->editLine(productId: 2, variantId: 22, quantity: 1);
        $this->assertDatabaseHas('order_lists', ['id' => 1, 'purchase_point' => 30]);
    }

    public function test_changing_only_the_price_keeps_the_points_of_the_order(): void
    {
        DB::table('products')->where('id', 1)->update(['purchase_point' => 5]);

        $this->editLine(productId: 1, variantId: 11, quantity: 2);

        $this->assertDatabaseHas('order_lists', ['id' => 1, 'purchase_point' => 100]);
    }

    public function test_a_used_phone_keeps_its_own_points(): void
    {
        DB::table('order_lists')->where('id', 1)->update(['pre_owned_id' => 9, 'quantity' => 1, 'purchase_point' => 70]);

        $this->editLine(productId: 2, variantId: 22, quantity: 1);

        $this->assertDatabaseHas('order_lists', ['id' => 1, 'purchase_point' => 70]);
    }

    public function test_a_product_added_by_staff_brings_its_points(): void
    {
        $this->postJson('/api/admin/ecommerce/orders/1/add-item', ['items' => [
            ['product_id' => 2, 'product_variant_id' => 22, 'quantity' => 2, 'product_price' => 400],
        ]])->assertOk();

        $this->assertDatabaseHas('order_lists', ['product_id' => 2, 'quantity' => 2, 'purchase_point' => 60]);
    }

    private function complete(): void
    {
        Order::query()->findOrFail(1)->update(['status' => StatusEnum::Complete->value]);
    }

    private function editLine(int $productId, int $variantId, int $quantity): void
    {
        $this->patchJson('/api/admin/ecommerce/orders/1/update-item-variant', [
            'order_list_id' => 1,
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'quantity' => $quantity,
            'product_price' => 450,
        ])->assertOk();
    }

    private function assertBalance(int $points): void
    {
        $this->assertDatabaseHas('contacts', ['id' => 1, 'total_points' => $points]);
    }

    private function createSchema(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('total_points')->default(0);
            $table->unsignedBigInteger('elite_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('elites', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('point');
            $table->softDeletes();
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('type');
            $table->unsignedInteger('points');
            $table->unsignedBigInteger('balance_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('purchase_point')->nullable();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('invoice_number');
            $table->unsignedInteger('status');
            foreach (['sub_total', 'grand_total', 'due_amount', 'payable_amount', 'discount_total', 'shipping_charge'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('pre_owned_id')->nullable();
            $table->decimal('product_price', 12, 2);
            $table->string('discount_type')->nullable();
            foreach (['discount_value', 'discount_amount', 'discount_total', 'final_price'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('purchase_point')->default(0);
            $table->unsignedInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
