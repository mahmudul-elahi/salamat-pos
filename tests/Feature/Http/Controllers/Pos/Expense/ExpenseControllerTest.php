<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Expense;

use App\Models\Permission\Permission;
use App\Models\Pos\Expense\Expense;
use App\Models\Pos\Expense\ExpenseItem;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpenseControllerTest extends TestCase
{
    private const string ITEMS_MIGRATION = 'migrations/2026_12_24_160000_create_expense_items_table.php';

    private const int RENT = 1;

    private const int FOOD = 2;

    private const int CASH = 1;

    private const int DIRECTOR_CARD = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        DB::table('expense_categories')->insert([['id' => self::RENT, 'name' => 'Rent'], ['id' => self::FOOD, 'name' => 'Food']]);
        DB::table('payment_methods')->insert([
            ['id' => self::CASH, 'name' => 'Cash', 'director_id' => null],
            ['id' => self::DIRECTOR_CARD, 'name' => 'Director card', 'director_id' => 9],
        ]);
        DB::table('investment_categories')->insert(['id' => 4, 'name' => 'Director', 'director_id' => 9]);
    }

    public function test_several_categories_and_amounts_are_saved_as_one_expense(): void
    {
        $user = $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload([
            'items' => [
                ['expense_category_id' => self::RENT, 'amount' => 20000],
                ['expense_category_id' => self::FOOD, 'amount' => 350.5],
            ],
            'attachments' => ['https://cdn.test/bill.pdf'],
        ]))->assertOk();

        $expense = Expense::query()->sole();
        $this->assertSame(20350.5, $expense->amount);
        $this->assertSame($user->id, (int) $expense->created_by);
        $this->assertSame([[self::RENT, 20000.0], [self::FOOD, 350.5]], $this->itemsOf($expense));
        $this->assertSame(['https://cdn.test/bill.pdf'], $expense->attachments()->pluck('link')->all());
    }

    public function test_an_expense_paid_by_a_director_adds_one_deposit_of_its_total(): void
    {
        $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload([
            'payment_method_id' => self::DIRECTOR_CARD,
            'items' => [
                ['expense_category_id' => self::RENT, 'amount' => 20000],
                ['expense_category_id' => self::FOOD, 'amount' => 350],
            ],
        ]))->assertOk();

        $deposit = DB::table('investments')->sole();
        $this->assertSame(Expense::query()->sole()->id, (int) $deposit->expense_id);
        $this->assertEquals(20350, $deposit->amount);
    }

    public function test_a_wrong_row_is_named_and_nothing_is_saved(): void
    {
        $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload([
            'items' => [
                ['expense_category_id' => self::RENT, 'amount' => 20000],
                ['expense_category_id' => '', 'amount' => ''],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'items.1.expense_category_id' => 'The category field is required.',
            'items.1.amount' => 'The amount field is required.',
        ]);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_one_category_and_amount_without_rows_still_works(): void
    {
        $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload(['expense_category_id' => self::RENT, 'amount' => 500]))
            ->assertOk()
            ->assertJsonPath('message', 'Expense has been created successfully');
        $this->postJson(route('expenses.store'), $this->payload())->assertJsonValidationErrors(['expense_category_id', 'amount']);

        $this->assertSame([[self::RENT, 500.0]], $this->itemsOf(Expense::query()->sole()));
    }

    public function test_editing_replaces_the_items_of_only_that_expense(): void
    {
        $this->signInEmployeeWithPermission('update_expenses');
        $first = $this->expense([[self::RENT, 100], [self::FOOD, 50]]);
        $second = $this->expense([[self::RENT, 200]]);

        $this->patchJson(route('expenses.update', $first), $this->payload(['title' => 'New title', 'items' => [
            ['expense_category_id' => self::FOOD, 'amount' => 150],
            ['expense_category_id' => self::RENT, 'amount' => 30],
        ]]))->assertOk();

        $first->refresh();
        $this->assertSame(['New title', 180.0], [$first->title, $first->amount]);
        $this->assertSame([[self::FOOD, 150.0], [self::RENT, 30.0]], $this->itemsOf($first));
        $this->assertSame([[self::RENT, 200.0]], $this->itemsOf($second));
    }

    public function test_an_expense_with_several_items_cannot_be_saved_without_them(): void
    {
        $this->signInEmployeeWithPermission('update_expenses');
        $expense = $this->expense([[self::RENT, 100], [self::FOOD, 50]]);

        $this->patchJson(route('expenses.update', $expense), $this->payload(['expense_category_id' => self::RENT, 'amount' => 150]))
            ->assertJsonValidationErrors('items');

        $this->assertCount(2, $this->itemsOf($expense));
    }

    public function test_the_list_shows_one_row_with_every_item(): void
    {
        $this->signInEmployeeWithPermission('view_expenses');
        $this->expense([[self::RENT, 100], [self::FOOD, 50]]);
        $this->expense([[self::RENT, 200]]);

        $this->getJson(route('expenses.index', ['category' => self::FOOD]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', 150)
            ->assertJsonPath('data.0.items.*.category.name', ['Rent', 'Food'])
            ->assertJsonPath('data.0.items.*.amount', [100, 50]);
    }

    public function test_the_report_of_one_category_counts_only_its_amounts(): void
    {
        $this->signInEmployeeWithPermission('view_expense_reports');
        $this->expense([[self::RENT, 100], [self::FOOD, 50]]);
        $this->expense([[self::FOOD, 25]]);

        $this->getJson(route('expense_reports.view'))
            ->assertOk()
            ->assertJsonPath('data.1.items.*.category.name', ['Rent', 'Food'])
            ->assertJsonPath('data.*.amount', [25, 150])
            ->assertJsonPath('grand_total.amount', 175);

        $this->getJson(route('expense_reports.view', ['category' => self::FOOD]))
            ->assertOk()
            ->assertJsonPath('data.1.items.*.category.name', ['Food'])
            ->assertJsonPath('data.*.amount', [25, 50])
            ->assertJsonPath('grand_total.amount', 75);
    }

    public function test_a_search_stays_within_the_chosen_category(): void
    {
        $this->signInEmployeeWithPermission('view_expenses');
        $rent = $this->expense([[self::RENT, 100]]);
        $food = $this->expense([[self::FOOD, 100]]);

        $this->getJson(route('expenses.index', ['search' => 'Office', 'category' => self::FOOD]))->assertJsonPath('data.*.id', [$food->id]);
        $this->getJson(route('expenses.index', ['search' => "EXP-{$rent->id}", 'category' => self::FOOD]))->assertJsonPath('data', []);
    }

    public function test_the_statement_can_be_filtered_by_shop_and_payment_method(): void
    {
        $this->signInEmployeeWithPermission('view_expense_statements');
        DB::table('tenants')->insert([['id' => 6, 'name' => 'A-Block'], ['id' => 7, 'name' => 'Other shop']]);

        foreach ([6 => 100, 7 => 30] as $shopId => $amount) {
            $expense = $this->expense([[self::RENT, $amount]]);
            $expense->forceFill(['tenant_id' => $shopId, 'date' => now()->toDateString()])->save();
            DB::table('transactions')->insert([
                'model_type' => Expense::class, 'model_id' => $expense->id, 'amount' => $amount,
                'tenant_id' => $shopId, 'payment_method_id' => self::CASH,
            ]);
        }

        foreach (['shop', 'warehouse'] as $filter) {
            $this->getJson(route('expense_statements.view', [$filter => 6, 'payment_method' => self::CASH]))
                ->assertOk()
                ->assertJsonPath('data.*.warehouse_name', ['A-Block'])
                ->assertJsonPath('grand_total.paid_amount', 100);
        }
    }

    public function test_a_category_with_expenses_cannot_be_deleted(): void
    {
        $this->signInEmployeeWithPermission('delete_expense_categories');
        $this->expense([[self::RENT, 100], [self::FOOD, 50]]);
        $unused = DB::table('expense_categories')->insertGetId(['name' => 'Unused']);

        $this->deleteJson(route('expense-categories.destroy', self::FOOD))->assertUnprocessable();
        $this->deleteJson(route('expense-categories.destroy', $unused))->assertOk();

        $this->assertSame([self::RENT, self::FOOD], DB::table('expense_categories')->pluck('id')->all());
        $this->assertDatabaseCount('expense_items', 2);
    }

    public function test_the_migration_gives_every_existing_expense_its_item(): void
    {
        $migration = require database_path(self::ITEMS_MIGRATION);
        $migration->down();
        $expense = Expense::query()->create(['title' => 'Old', 'date' => '2026-01-01', 'expense_category_id' => self::FOOD, 'amount' => 75.25]);

        $migration->up();

        $this->assertSame([[self::FOOD, 75.25]], $this->itemsOf($expense));
    }

    /**
     * @param  array<int, array{0: int, 1: float|int}>  $items
     */
    private function expense(array $items): Expense
    {
        $expense = Expense::query()->create([
            'title' => 'Office costs', 'date' => '2026-12-24', 'payment_method_id' => self::CASH,
            'expense_category_id' => $items[0][0], 'amount' => array_sum(array_column($items, 1)),
        ]);
        $expense->items()->createMany(array_map(fn (array $item): array => ['expense_category_id' => $item[0], 'amount' => $item[1]], $items));

        return $expense;
    }

    /**
     * @return array<int, array{0: int, 1: float}>
     */
    private function itemsOf(Expense $expense): array
    {
        return $expense->items()->get()->map(fn (ExpenseItem $item): array => [(int) $item->expense_category_id, $item->amount])->all();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['title' => 'Office costs', 'date' => '2026-12-24', 'note' => 'December', 'payment_method_id' => self::CASH, ...$overrides];
    }

    private function signInEmployeeWithPermission(string $permissionName): User
    {
        $employee = User::query()->forceCreate(['name' => 'Employee', 'email' => 'employee@example.test', 'password' => 'secret']);

        $role = Role::query()->create(['name' => 'Accountant']);
        $role->permissions()->attach(Permission::query()->create(['name' => $permissionName]));
        $employee->roles()->attach($role);

        Sanctum::actingAs($employee);

        return $employee;
    }

    private function createSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('user_id');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('group_name')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id');
            $table->foreignId('role_id');
        });

        foreach (['tenants', 'expense_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('logo')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('value')->nullable();
            $table->nullableMorphs('settingable');
        });

        foreach (['payment_methods', 'investment_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('logo')->nullable();
                $table->unsignedBigInteger('director_id')->nullable();
                $table->unsignedBigInteger('tenant_id')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->date('date');
            $table->foreignId('expense_category_id');
            $table->decimal('amount', 15, 2);
            $table->text('note')->nullable();
            $table->string('status')->default('due');
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
        });

        (require database_path(self::ITEMS_MIGRATION))->up();

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->decimal('amount', 15, 2);
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('link');
            $table->morphs('model');
            $table->timestamps();
        });

        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title');
            $table->date('date');
            $table->unsignedBigInteger('investment_category_id');
            $table->decimal('amount', 15, 2);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('expense_id')->nullable();
            $table->timestamps();
        });
    }
}
