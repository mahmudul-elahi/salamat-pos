<?php

namespace Tests\Feature\Models\Pos\Transaction;

use App\Models\Pos\Ledger\Ledger;
use App\Models\Pos\Transaction\Transaction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sale and purchase deletion call Transaction::ledgers() to detach and delete the
 * payment's ledger entries; the relation was missing, so every deletion failed.
 */
class TransactionLedgersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('ledger_id');
            $table->unsignedBigInteger('transaction_id');
            $table->primary(['ledger_id', 'transaction_id']);
        });

        DB::table('transactions')->insert([['id' => 1, 'tenant_id' => 6], ['id' => 2, 'tenant_id' => 6]]);
        DB::table('ledgers')->insert([['id' => 10, 'tenant_id' => 6], ['id' => 11, 'tenant_id' => 6], ['id' => 12, 'tenant_id' => 6]]);
        DB::table('ledger_transactions')->insert([
            ['ledger_id' => 10, 'transaction_id' => 1],
            ['ledger_id' => 11, 'transaction_id' => 1],
            ['ledger_id' => 12, 'transaction_id' => 2],
        ]);
    }

    public function test_ledgers_returns_only_the_ledgers_linked_to_the_transaction(): void
    {
        $ledgers = Transaction::query()->findOrFail(1)->ledgers()->get();

        $this->assertSame([10, 11], $ledgers->pluck('id')->sort()->values()->all());
        $this->assertContainsOnlyInstancesOf(Ledger::class, $ledgers);
    }

    public function test_detach_removes_only_that_link(): void
    {
        Transaction::query()->findOrFail(1)->ledgers()->detach(10);

        $this->assertSame(0, DB::table('ledger_transactions')->where(['ledger_id' => 10, 'transaction_id' => 1])->count());
        $this->assertSame(2, DB::table('ledger_transactions')->count());
    }

    public function test_relation_is_the_inverse_of_ledger_transactions(): void
    {
        $this->assertSame([1], Ledger::query()->findOrFail(11)->transactions()->pluck('transactions.id')->all());
    }
}
