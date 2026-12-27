<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\Tenant\Tenant;
use App\Models\User;
use App\Services\Pos\Feed\FeedAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesFeedSchema
{
    protected function createFeedSchema(): void
    {
        config(['broadcasting.default' => 'null', 'feed.fcm_credentials' => null]);

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('status')->default('active');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid()->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->boolean('is_ecommerce')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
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

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
        });

        foreach (['sales' => 'sale', 'purchases' => 'purchase'] as $documents => $document) {
            Schema::create($documents, function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id');
                $table->foreignId('contact_id')->nullable();
                $table->foreignId('created_by')->nullable();
                $table->date('date');
                $table->unsignedInteger('invoice_number')->nullable();
                $table->string('full_invoice_number')->nullable();
                $table->decimal('grand_total', 15, 2)->default(0);
                $table->string('status')->default('due');
                $table->text('note')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });

            Schema::create("{$document}_items", function (Blueprint $table) use ($document) {
                $table->id();
                $table->foreignId("{$document}_id");
                $table->foreignId('product_id');
                $table->integer('quantity');
                $table->softDeletes();
            });
        }

        foreach (['incomes' => 'income', 'investments' => 'investment', 'expenses' => 'expense'] as $table => $kind) {
            Schema::create($table, function (Blueprint $table) use ($kind) {
                $table->id();
                $table->foreignId('tenant_id');
                $table->foreignId('contact_id')->nullable();
                $table->foreignId("{$kind}_category_id")->nullable();
                $table->foreignId('created_by')->nullable();
                $table->string('title')->nullable();
                $table->date('date');
                $table->decimal('amount', 15, 2);
                $table->string('status')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('payment_method_id')->nullable();
            $table->date('date');
            $table->string('full_invoice_number')->nullable();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('payment_method_id')->nullable();
            $table->date('date');
            $table->string('full_invoice_number')->nullable();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->foreignId('ledger_id');
            $table->foreignId('transaction_id');
        });

        Schema::create('cash_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_tenant_id');
            $table->foreignId('to_tenant_id');
            $table->decimal('amount', 15, 2);
            $table->string('reference_no')->nullable();
            $table->date('transfer_date');
            $table->string('status');
            $table->timestamps();
            $table->softDeletes();
        });

        // The feed's own tables come from the real migrations.
        foreach (glob(database_path('migrations/*_create_feed_*.php')) as $migration) {
            (require $migration)->up();
        }
    }

    protected function createShop(string $name, bool $isEcommerce = false): Tenant
    {
        return Tenant::query()->create(['name' => $name, 'is_ecommerce' => $isEcommerce, 'status' => 'active']);
    }

    /**
     * Someone whose role may use the app.
     *
     * @param  array<int, Tenant>  $shops
     */
    protected function createEmployee(array $shops, string ...$permissions): User
    {
        $user = $this->createUser();
        $role = Role::query()->create(['name' => 'Sales']);

        foreach ([FeedAccess::APP_PERMISSION, ...$permissions] as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        $user->roles()->attach($role);
        $user->tenants()->attach(collect($shops)->pluck('id'));

        return $user;
    }

    private function createUser(): User
    {
        return User::withoutEvents(fn () => User::query()->forceCreate([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'status' => 'active',
        ]));
    }

    protected function createAdmin(): User
    {
        $user = $this->createUser();
        $user->roles()->attach(Role::query()->create(['name' => 'Administrator', 'is_admin' => true, 'is_default' => true]));

        return $user;
    }
}
