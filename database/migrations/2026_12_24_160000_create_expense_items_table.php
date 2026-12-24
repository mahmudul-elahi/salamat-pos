<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An expense can cover several categories, each with its own amount. Every existing
     * expense gets the one item it has today.
     */
    public function up(): void
    {
        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        DB::table('expense_items')->insertUsing(
            ['expense_id', 'expense_category_id', 'amount', 'created_at', 'updated_at'],
            DB::table('expenses')->select('id', 'expense_category_id', 'amount', 'created_at', 'updated_at')->orderBy('id'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_items');
    }
};
