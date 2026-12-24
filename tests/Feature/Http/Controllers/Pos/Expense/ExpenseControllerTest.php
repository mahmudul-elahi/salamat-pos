<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Expense;

use App\Models\Permission\Permission;
use App\Models\Pos\Expense\Expense;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpenseControllerTest extends TestCase
{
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

    public function test_each_category_and_amount_becomes_its_own_expense(): void
    {
        $user = $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload([
            'items' => [
                ['expense_category_id' => self::RENT, 'amount' => 20000],
                ['expense_category_id' => self::FOOD, 'amount' => 350.5],
            ],
            'attachments' => ['https://cdn.test/bill.pdf'],
        ]))->assertOk()->assertJsonPath('message', '2 expenses have been created successfully');

        $shared = ['title' => 'Office costs', 'date' => '2026-12-24', 'note' => 'December', 'payment_method_id' => self::CASH, 'created_by' => $user->id];
        $this->assertDatabaseCount('expenses', 2);
        $this->assertDatabaseHas('expenses', ['expense_category_id' => self::RENT, 'amount' => 20000, ...$shared]);
        $this->assertDatabaseHas('expenses', ['expense_category_id' => self::FOOD, 'amount' => 350.5, ...$shared]);

        foreach (Expense::all() as $expense) {
            $this->assertSame(['https://cdn.test/bill.pdf'], $expense->attachments()->pluck('link')->all());
        }
    }

    public function test_each_expense_paid_by_a_director_adds_its_own_deposit(): void
    {
        $this->signInEmployeeWithPermission('create_expenses');

        $this->postJson(route('expenses.store'), $this->payload([
            'payment_method_id' => self::DIRECTOR_CARD,
            'items' => [
                ['expense_category_id' => self::RENT, 'amount' => 20000],
                ['expense_category_id' => self::FOOD, 'amount' => 350],
            ],
        ]))->assertOk();

        $this->assertSame(
            Expense::query()->orderBy('id')->pluck('amount', 'id')->map(fn ($amount): float => (float) $amount)->all(),
            DB::table('investments')->orderBy('expense_id')->pluck('amount', 'expense_id')->map(fn ($amount): float => (float) $amount)->all(),
        );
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

        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_editing_changes_only_that_expense(): void
    {
        $this->signInEmployeeWithPermission('update_expenses');
        $attributes = ['title' => 'Office costs', 'date' => '2026-12-24', 'expense_category_id' => self::RENT, 'payment_method_id' => self::CASH];
        $first = Expense::query()->create([...$attributes, 'amount' => 100]);
        $second = Expense::query()->create([...$attributes, 'amount' => 200]);

        $this->patchJson(route('expenses.update', $first), $this->payload(['expense_category_id' => self::FOOD, 'amount' => 150]))->assertOk();

        $this->assertDatabaseHas('expenses', ['id' => $first->id, 'expense_category_id' => self::FOOD, 'amount' => 150]);
        $this->assertDatabaseHas('expenses', ['id' => $second->id, 'expense_category_id' => self::RENT, 'amount' => 200]);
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
                $table->timestamps();
            });
        }

        foreach (['payment_methods', 'investment_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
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
