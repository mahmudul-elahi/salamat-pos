<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which offers the website's flash sale slider shows. The offer it showed before this column
 * existed (the newest active flash sale) starts ticked, so the website doesn't change.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->boolean('show_on_slider')->default(false)->after('is_active');
        });

        $currentOfferId = DB::table('offers')
            ->where('is_active', true)
            ->where('type', 'flash_sale')
            ->latest()
            ->value('id');

        DB::table('offers')->where('id', $currentOfferId)->update(['show_on_slider' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('show_on_slider');
        });
    }
};
