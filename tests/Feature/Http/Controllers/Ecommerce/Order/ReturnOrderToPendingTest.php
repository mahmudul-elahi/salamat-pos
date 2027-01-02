<?php

namespace Tests\Feature\Http\Controllers\Ecommerce\Order;

use App\Enums\StatusEnum;
use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Http\Controllers\Pos\Courier\BuildsCourierSchema;
use Tests\TestCase;

class ReturnOrderToPendingTest extends TestCase
{
    use BuildsCourierSchema;

    private const int ORDER_ID = 1;

    private const int TENANT_ID = 7;

    private const string SERIAL_NUMBER = '1351812542000441';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Authenticate::class,
            AuthorizeMiddleware::class,
            PermissionMiddleware::class,
            EnsureUserBelongsToTenant::class,
        ]);

        $this->createSchema();
        $this->seedOrder();
        $this->signIn(isAppAdmin: true);
    }

    #[TestWith([StatusEnum::Confirmed])]
    #[TestWith([StatusEnum::Rejected])]
    public function test_order_without_a_sale_goes_back_to_pending(StatusEnum $status): void
    {
        $this->setOrderStatus($status);

        $this->returnToPending()->assertOk();

        $this->assertOrderStatus(StatusEnum::Pending);
    }

    public function test_approved_order_goes_back_to_pending_with_its_sale_and_stock_undone(): void
    {
        $this->approve()->assertOk();
        $this->assertDatabaseHas('stocks', ['tenant_id' => self::TENANT_ID, 'quantity' => 4]);
        $this->assertDatabaseCount('profit_loss_summaries', 1);

        $this->returnToPending()->assertOk();

        $this->assertOrderStatus(StatusEnum::Pending);
        $this->assertSoftDeleted('sales', ['order_id' => self::ORDER_ID]);
        $this->assertSoftDeleted('sale_items', ['serial_number' => self::SERIAL_NUMBER]);
        $this->assertDatabaseHas('stocks', ['tenant_id' => self::TENANT_ID, 'quantity' => 5]);
        $this->assertDatabaseHas('tenant_product_serials', ['tenant_id' => self::TENANT_ID, 'status' => 'purchase']);
        $this->assertDatabaseCount('profit_loss_summaries', 0);
    }

    public function test_order_can_be_approved_again_with_the_same_serial_after_going_back_to_pending(): void
    {
        $this->approve()->assertOk();
        $this->returnToPending()->assertOk();

        $this->approve()->assertOk();

        $this->assertOrderStatus(StatusEnum::Approved);
        $this->assertSame(1, DB::table('sales')->whereNull('deleted_at')->count());
        $this->assertDatabaseHas('stocks', ['tenant_id' => self::TENANT_ID, 'quantity' => 4]);
    }

    public function test_stock_is_not_restored_twice_when_the_sale_was_already_deleted(): void
    {
        $this->approve()->assertOk();
        DB::table('sales')->update(['deleted_at' => now()]);
        DB::table('stocks')->update(['quantity' => 5]);

        $this->returnToPending()->assertOk();

        $this->assertOrderStatus(StatusEnum::Pending);
        $this->assertDatabaseHas('stocks', ['quantity' => 5]);
    }

    public function test_returns_400_when_the_sale_has_a_payment(): void
    {
        $this->approve()->assertOk();
        DB::table('transactions')->insert(['model_type' => 'App\Models\Pos\Sale\Sale', 'model_id' => 1, 'tenant_id' => self::TENANT_ID, 'amount' => 500]);

        $this->returnToPending()->assertBadRequest();

        $this->assertApprovalUntouched();
    }

    public function test_returns_400_when_the_sale_has_a_return(): void
    {
        $this->approve()->assertOk();
        DB::table('sale_return_items')->insert(['sale_id' => 1]);

        $this->returnToPending()->assertBadRequest();

        $this->assertApprovalUntouched();
    }

    public function test_returns_400_when_the_sale_has_an_active_courier_parcel(): void
    {
        $this->approve()->assertOk();
        $this->bookCourier('pending');

        $this->returnToPending()->assertBadRequest();

        $this->assertApprovalUntouched();
    }

    public function test_cancelled_courier_parcel_does_not_block_going_back_to_pending(): void
    {
        $this->approve()->assertOk();
        $this->bookCourier('cancelled');

        $this->returnToPending()->assertOk();

        $this->assertOrderStatus(StatusEnum::Pending);
    }

    public function test_returns_400_when_an_approved_order_is_not_linked_to_a_sale(): void
    {
        $this->setOrderStatus(StatusEnum::Approved);

        $this->returnToPending()->assertBadRequest();

        $this->assertOrderStatus(StatusEnum::Approved);
    }

    public function test_returns_400_for_a_completed_order(): void
    {
        $this->setOrderStatus(StatusEnum::Complete);

        $this->returnToPending()->assertBadRequest();

        $this->assertOrderStatus(StatusEnum::Complete);
    }

    public function test_returns_403_for_an_approved_order_without_the_approve_permission(): void
    {
        $this->approve()->assertOk();
        $this->signIn(isAppAdmin: false);

        $this->returnToPending()->assertForbidden();

        $this->assertApprovalUntouched();
    }

    #[TestWith(['confirm'])]
    #[TestWith(['hold'])]
    #[TestWith(['resume'])]
    public function test_returns_400_when_an_approved_order_is_moved_back_without_undoing_its_sale(string $action): void
    {
        $this->approve()->assertOk();

        $this->patchJson('/api/admin/ecommerce/orders/'.self::ORDER_ID.'/'.$action)->assertBadRequest();

        $this->assertApprovalUntouched();
    }

    private function returnToPending(): TestResponse
    {
        return $this->patchJson('/api/admin/ecommerce/orders/'.self::ORDER_ID.'/pending');
    }

    private function approve(): TestResponse
    {
        return $this->postJson('/api/admin/ecommerce/orders/order-status/'.self::ORDER_ID.'/approved', [
            'orders' => [[
                'order_list_id' => 1,
                'serials' => [['serial_number' => self::SERIAL_NUMBER, 'tenant_id' => self::TENANT_ID]],
            ]],
        ]);
    }

    private function signIn(bool $isAppAdmin): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('isAppAdmin')->andReturn($isAppAdmin);
        $user->shouldReceive('can')->andReturn($isAppAdmin);

        $this->actingAs($user);
    }

    private function setOrderStatus(StatusEnum $status): void
    {
        DB::table('orders')->where('id', self::ORDER_ID)->update(['status' => $status->value]);
    }

    private function assertOrderStatus(StatusEnum $status): void
    {
        $this->assertDatabaseHas('orders', ['id' => self::ORDER_ID, 'status' => $status->value]);
    }

    private function assertApprovalUntouched(): void
    {
        $this->assertOrderStatus(StatusEnum::Approved);
        $this->assertNotSoftDeleted('sales', ['order_id' => self::ORDER_ID]);
        $this->assertDatabaseHas('stocks', ['tenant_id' => self::TENANT_ID, 'quantity' => 4]);
        $this->assertDatabaseHas('tenant_product_serials', ['tenant_id' => self::TENANT_ID, 'status' => 'sale']);
    }

    private function bookCourier(string $status): void
    {
        DB::table('courier_orders')->insert([
            'sale_id' => 1,
            'recipient_name' => 'Customer',
            'recipient_phone' => '01700000000',
            'recipient_address' => 'Dhaka',
            'status' => $status,
        ]);
    }

    private function seedOrder(): void
    {
        DB::table('tenants')->insert(['id' => self::TENANT_ID, 'name' => 'Warehouse']);
        DB::table('contacts')->insert(['id' => 1, 'name' => 'Customer']);
        DB::table('products')->insert(['id' => 366, 'product_name' => 'Charger']);
        DB::table('product_variants')->insert(['id' => 1631, 'product_id' => 366]);
        DB::table('product_serials')->insert(['id' => 1, 'serial_number' => self::SERIAL_NUMBER, 'product_id' => 366, 'product_variant_id' => 1631]);
        DB::table('tenant_product_serials')->insert(['tenant_id' => self::TENANT_ID, 'product_serial_id' => 1, 'status' => 'purchase']);
        DB::table('stocks')->insert(['tenant_id' => self::TENANT_ID, 'product_id' => 366, 'product_variant_id' => 1631, 'quantity' => 5]);
        DB::table('orders')->insert(['id' => self::ORDER_ID, 'contact_id' => 1, 'address' => 'Dhaka', 'grand_total' => 1000, 'status' => StatusEnum::Confirmed->value]);
        DB::table('order_lists')->insert(['id' => 1, 'order_id' => self::ORDER_ID, 'product_id' => 366, 'product_variant_id' => 1631, 'product_price' => 1000, 'quantity' => 1]);
    }

    private function createSchema(): void
    {
        $this->buildCourierSchema();

        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->date('date')->nullable();
            $table->text('address')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->string('additional_charge_name')->nullable();
            $table->string('coupon_code')->nullable();
            foreach (['sub_total', 'order_tax', 'shipping_cost', 'grand_total', 'additional_charge', 'coupon_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->softDeletes();
        });

        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
        });

        Schema::create('tenant_product_serials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_serial_id');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->integer('quantity');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->text('address')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->unsignedInteger('status');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_care_id')->nullable();
            $table->unsignedBigInteger('pre_owned_care_id')->nullable();
            $table->decimal('product_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->string('serial_number');
            $table->string('sale_type')->default('regular');
            $table->string('discount_type')->nullable();
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number');
            $table->decimal('unit_price', 12, 2);
            $table->softDeletes();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->date('date');
            $table->string('full_invoice_number');
            $table->softDeletes();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->softDeletes();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('tenant_id');
            $table->decimal('amount', 12, 2);
            $table->softDeletes();
        });

        Schema::create('profit_loss_summaries', function (Blueprint $table) {
            $table->id();
            foreach (['sale_id', 'tenant_id', 'product_id', 'product_variant_id'] as $column) {
                $table->unsignedBigInteger($column);
            }
            $table->date('sale_date');
            $table->string('full_invoice_number')->nullable();
            $table->integer('quantity');
            $table->string('discount_type')->nullable();
            foreach (['sale_unit_price', 'purchase_unit_price', 'discount_amount', 'total_sale_price', 'total_purchase_price', 'profit_loss'] as $column) {
                $table->decimal($column, 12, 2);
            }
            $table->timestamps();
        });
    }
}
