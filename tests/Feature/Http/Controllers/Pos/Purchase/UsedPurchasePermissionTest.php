<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Purchase;

use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Adding a used purchase has its own permission, separate from creating a normal purchase.
 */
class UsedPurchasePermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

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

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
        });
    }

    public function test_returns_403_when_the_employee_can_only_create_normal_purchases(): void
    {
        $this->signInEmployeeWithPermission('create_purchases');

        $this->postJson(route('used_purchases.create'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');
    }

    public function test_lets_an_employee_with_the_used_purchase_permission_through_to_validation(): void
    {
        $this->signInEmployeeWithPermission('create_used_purchases');

        $this->postJson(route('used_purchases.create'))
            ->assertUnprocessable();
    }

    private function signInEmployeeWithPermission(string $permissionName): void
    {
        $employee = User::query()->forceCreate([
            'name' => 'Employee',
            'email' => 'employee@example.test',
            'password' => 'secret',
        ]);

        $role = Role::query()->create(['name' => 'Accounts']);
        $role->permissions()->attach(Permission::query()->create(['name' => $permissionName]));

        $employee->roles()->attach($role);

        Sanctum::actingAs($employee);
    }
}
