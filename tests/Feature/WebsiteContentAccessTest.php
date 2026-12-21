<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Website content belongs to the website shops, which employees can't be assigned to,
 * so access depends on permissions alone.
 */
class WebsiteContentAccessTest extends TestCase
{
    private const int SALAMAT_WEBSITE_ID = 3;

    private const int TEKZO_WEBSITE_ID = 4;

    private const int PHYSICAL_SHOP_ID = 7;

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
            $table->string('slug')->nullable();
            $table->boolean('is_ecommerce')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
        });

        Schema::create('news', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->string('heading')->nullable();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('image')->nullable();
            $table->longText('description')->nullable();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->longText('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('seo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->nullableMorphs('model');
            $table->string('title')->nullable();
            $table->string('description')->nullable();
            $table->string('tags')->nullable();
            $table->timestamps();
        });

        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->string('name')->nullable();
            $table->longText('value')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        DB::table('tenants')->insert([
            ['id' => self::SALAMAT_WEBSITE_ID, 'name' => 'Salamat Innovation', 'slug' => 'salamat-innovation', 'is_ecommerce' => true],
            ['id' => self::TEKZO_WEBSITE_ID, 'name' => 'TEKZO', 'slug' => 'tekzo', 'is_ecommerce' => true],
            ['id' => self::PHYSICAL_SHOP_ID, 'name' => 'TEKZO Online Shop', 'slug' => 'tekzo-online-shop', 'is_ecommerce' => false],
        ]);
    }

    /**
     * @return array<string, array{string, string, string, int}>
     */
    public static function websiteContent(): array
    {
        return [
            'news' => ['news', 'news', 'heading', self::SALAMAT_WEBSITE_ID],
            'blogs' => ['blogs', 'news', 'heading', self::TEKZO_WEBSITE_ID],
            'pages' => ['pages', 'pages', 'title', self::SALAMAT_WEBSITE_ID],
        ];
    }

    #[DataProvider('websiteContent')]
    public function test_it_updates_content_for_a_permitted_employee_not_assigned_to_the_website(string $resource, string $table, string $titleColumn, int $websiteId): void
    {
        $this->signInEmployeeWithPermission("update_{$resource}");
        $id = $this->createContent($table, $titleColumn, $websiteId);

        $this->patchJson(route("{$resource}.update", $id), $this->payload($websiteId))->assertOk();

        $this->assertDatabaseHas($table, ['id' => $id, 'tenant_id' => $websiteId, $titleColumn => 'New title']);
    }

    #[DataProvider('websiteContent')]
    public function test_it_returns_403_when_updating_content_without_the_update_permission(string $resource, string $table, string $titleColumn, int $websiteId): void
    {
        $this->signInEmployeeWithPermission("view_{$resource}");
        $id = $this->createContent($table, $titleColumn, $websiteId);

        $this->patchJson(route("{$resource}.update", $id), $this->payload($websiteId))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');

        $this->assertDatabaseHas($table, ['id' => $id, $titleColumn => 'Old title']);
    }

    public function test_it_shows_a_policy_to_a_permitted_employee_not_assigned_to_the_website(): void
    {
        $this->signInEmployeeWithPermission('view_policy_settings');
        $id = $this->createPolicy();

        $this->getJson(route('policy_settings.index', ['type' => 'preorder-policy', 'tenant_id' => self::TEKZO_WEBSITE_ID]))
            ->assertOk()
            ->assertJsonCount(1, 'result')
            ->assertJsonPath('result.0.id', $id)
            ->assertJsonPath('result.0.value', 'Old policy');
    }

    public function test_it_returns_403_when_viewing_a_policy_without_the_view_permission(): void
    {
        $this->signInEmployeeWithPermission('view_pages');
        $this->createPolicy();

        $this->getJson(route('policy_settings.index', ['type' => 'preorder-policy', 'tenant_id' => self::TEKZO_WEBSITE_ID]))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');
    }

    public function test_it_updates_a_policy_for_a_permitted_employee_not_assigned_to_the_website(): void
    {
        $this->signInEmployeeWithPermission('update_policy_settings');
        $id = $this->createPolicy();

        $this->postJson(route('policy_settings.update', $id), ['value' => 'New policy', 'tenant_id' => self::TEKZO_WEBSITE_ID])
            ->assertOk();

        $this->assertDatabaseHas('widgets', ['id' => $id, 'tenant_id' => self::TEKZO_WEBSITE_ID, 'value' => 'New policy']);
    }

    public function test_it_returns_403_when_updating_a_policy_without_the_update_permission(): void
    {
        $this->signInEmployeeWithPermission('view_policy_settings');
        $id = $this->createPolicy();

        $this->postJson(route('policy_settings.update', $id), ['value' => 'New policy', 'tenant_id' => self::TEKZO_WEBSITE_ID])
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');

        $this->assertDatabaseHas('widgets', ['id' => $id, 'value' => 'Old policy']);
    }

    private function signInEmployeeWithPermission(string $permissionName): void
    {
        $employee = User::query()->forceCreate([
            'name' => 'Employee',
            'email' => 'employee@example.test',
            'password' => 'secret',
        ]);

        $role = Role::query()->create(['name' => 'Creative Head']);
        $role->permissions()->attach(Permission::query()->create(['name' => $permissionName]));

        $employee->roles()->attach($role);
        $employee->tenants()->attach(self::PHYSICAL_SHOP_ID);

        Sanctum::actingAs($employee);
    }

    private function createPolicy(): int
    {
        return DB::table('widgets')->insertGetId([
            'tenant_id' => self::TEKZO_WEBSITE_ID,
            'name' => 'Pre-Order Policy',
            'type' => 'preorder-policy',
            'value' => 'Old policy',
        ]);
    }

    private function createContent(string $table, string $titleColumn, int $websiteId): int
    {
        return DB::table($table)->insertGetId([
            'tenant_id' => $websiteId,
            $titleColumn => 'Old title',
            'slug' => 'content',
        ]);
    }

    /**
     * @return array<string, int|string>
     */
    private function payload(int $websiteId): array
    {
        return [
            'tenant_id' => $websiteId,
            'name' => 'Content',
            'heading' => 'New title',
            'title' => 'New title',
            'slug' => 'content',
        ];
    }
}
