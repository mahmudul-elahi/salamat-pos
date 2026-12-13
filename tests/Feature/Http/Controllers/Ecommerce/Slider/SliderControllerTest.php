<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Ecommerce\Slider;

use App\Models\Ecommerce\Slider\Slider;
use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SliderControllerTest extends TestCase
{
    private const int PHYSICAL_SHOP_ID = 7;

    private const int WEBSITE_SHOP_ID = 4;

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
            $table->boolean('is_ecommerce')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
        });

        Schema::create('sliders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->string('image')->nullable();
            $table->string('heading')->nullable();
            $table->string('url')->nullable();
            $table->integer('status')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('tenants')->insert([
            ['id' => self::WEBSITE_SHOP_ID, 'name' => 'TEKZO', 'is_ecommerce' => true],
            ['id' => self::PHYSICAL_SHOP_ID, 'name' => 'TEKZO Online Shop', 'is_ecommerce' => false],
        ]);
    }

    public function test_it_updates_a_website_slider_for_a_permitted_employee_not_assigned_to_that_shop(): void
    {
        $this->signInEmployeeWithPermission('update_sliders');
        $slider = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload(['heading' => 'New heading']))
            ->assertOk();

        $this->assertDatabaseHas('sliders', [
            'id' => $slider->id,
            'tenant_id' => self::WEBSITE_SHOP_ID,
            'heading' => 'New heading',
        ]);
    }

    public function test_it_creates_a_website_slider_for_a_permitted_employee_not_assigned_to_that_shop(): void
    {
        $this->signInEmployeeWithPermission('create_sliders');

        $this->postJson(route('sliders.store'), $this->sliderPayload(['heading' => 'Created']))
            ->assertOk();

        $this->assertDatabaseHas('sliders', [
            'tenant_id' => self::WEBSITE_SHOP_ID,
            'heading' => 'Created',
        ]);
    }

    public function test_it_returns_403_when_updating_a_slider_without_the_update_permission(): void
    {
        $this->signInEmployeeWithPermission('view_sliders');
        $slider = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload(['heading' => 'New heading']))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');

        $this->assertDatabaseHas('sliders', ['id' => $slider->id, 'heading' => 'Old heading']);
    }

    public function test_it_returns_401_when_updating_a_slider_as_a_guest(): void
    {
        $slider = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload())
            ->assertUnauthorized();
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

    private function createWebsiteSlider(): Slider
    {
        return Slider::query()->create($this->sliderPayload(['heading' => 'Old heading']));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sliderPayload(array $overrides = []): array
    {
        return array_merge([
            'tenant_id' => self::WEBSITE_SHOP_ID,
            'status' => 1,
            'image' => 'https://example.test/slider.jpg',
        ], $overrides);
    }
}
