<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            // "delivery" for a normal parcel; "reverse_pickup" and "exchange"
            // are follow-up parcels created from a delivered one (parent_id).
            $table->string('order_kind', 20)->default('delivery')->after('provider');
            $table->unsignedBigInteger('parent_id')->nullable()->after('order_kind')->index();
            $table->decimal('cod_fee', 10, 2)->nullable()->after('delivery_fee');
            $table->decimal('collected_amount', 12, 2)->nullable()->after('cod_fee');
            $table->string('cancellation_reason')->nullable()->after('special_instruction');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
            $table->dropColumn(['order_kind', 'parent_id', 'cod_fee', 'collected_amount', 'cancellation_reason']);
        });
    }
};
