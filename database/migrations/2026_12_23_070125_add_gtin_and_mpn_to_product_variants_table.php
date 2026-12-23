<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The barcode on the box (GTIN) and the maker's part number (MPN), which Google Shopping and the
 * Meta catalogue match products by. The barcode is text, so its leading zeros survive.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('gtin', 14)->nullable()->after('sku');
            $table->string('mpn', 70)->nullable()->after('gtin');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['gtin', 'mpn']);
        });
    }
};
