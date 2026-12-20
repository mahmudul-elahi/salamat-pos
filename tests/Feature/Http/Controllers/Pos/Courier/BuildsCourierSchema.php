<?php

namespace Tests\Feature\Http\Controllers\Pos\Courier;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The slice of the users / sales / courier_orders schema the courier
 * controllers touch, built fresh in sqlite for each test.
 */
trait BuildsCourierSchema
{
    protected function buildCourierSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('full_invoice_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courier_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('provider')->default('pathao');
            $table->string('order_kind', 20)->default('delivery');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('store_id')->nullable();
            $table->string('store_name')->nullable();
            $table->string('consignment_id')->nullable();
            $table->string('tracking_code')->nullable();
            $table->string('merchant_order_id')->nullable();
            $table->string('recipient_name');
            $table->string('recipient_phone');
            $table->string('recipient_alternative_phone')->nullable();
            $table->text('recipient_address');
            $table->string('recipient_district')->nullable();
            $table->string('recipient_thana')->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('recipient_city_id')->nullable();
            $table->string('recipient_city_name')->nullable();
            $table->string('recipient_zone_id')->nullable();
            $table->string('recipient_zone_name')->nullable();
            $table->string('recipient_area_id')->nullable();
            $table->string('recipient_area_name')->nullable();
            $table->unsignedTinyInteger('item_type')->default(2);
            $table->unsignedTinyInteger('delivery_type')->default(48);
            $table->unsignedInteger('item_quantity')->default(1);
            $table->decimal('item_weight', 8, 2)->default(0.5);
            $table->decimal('amount_to_collect', 12, 2)->default(0);
            $table->text('special_instruction')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->text('item_description')->nullable();
            $table->boolean('is_exchange')->default(false);
            $table->string('status')->default('pending');
            $table->string('payment_status')->nullable();
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->nullable();
            $table->decimal('cod_fee', 10, 2)->nullable();
            $table->decimal('collected_amount', 12, 2)->nullable();
            $table->json('raw_response')->nullable();
            $table->dateTime('courier_created_at')->nullable();
            $table->dateTime('courier_updated_at')->nullable();
            $table->timestamps();
        });
    }
}
