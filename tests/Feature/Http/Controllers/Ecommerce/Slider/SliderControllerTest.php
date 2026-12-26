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
            $table->string('mobile_image')->nullable();
            $table->string('heading')->nullable();
            $table->string('url')->nullable();
            $table->integer('status')->nullable();
            $table->integer('numbering')->nullable();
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

    public function test_it_lists_main_sliders_in_website_order(): void
    {
        $this->signInEmployeeWithPermission('view_sliders');
        $second = Slider::query()->create($this->sliderPayload(['heading' => 'Second', 'numbering' => 2]));
        $first = Slider::query()->create($this->sliderPayload(['heading' => 'First', 'numbering' => 1]));
        $unnumbered = Slider::query()->create($this->sliderPayload(['heading' => 'Unnumbered']));
        Slider::query()->create($this->sliderPayload(['heading' => 'A banner', 'status' => 11]));

        $this->getJson(route('sliders.lists'))
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.id', $unnumbered->id)
            ->assertJsonPath('1.id', $first->id)
            ->assertJsonPath('2.id', $second->id)
            ->assertJsonPath('1.tenant.name', 'TEKZO');
    }

    public function test_it_saves_a_new_slider_order(): void
    {
        $this->signInEmployeeWithPermission('update_sliders');
        $a = $this->createWebsiteSlider();
        $b = $this->createWebsiteSlider();
        $c = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.edit'), ['ids' => [$c->id, $a->id, $b->id]])
            ->assertOk();

        $this->assertSame(1, $c->fresh()->numbering);
        $this->assertSame(2, $a->fresh()->numbering);
        $this->assertSame(3, $b->fresh()->numbering);
    }

    public function test_it_refuses_to_order_banners_or_mix_shops(): void
    {
        $this->signInEmployeeWithPermission('update_sliders');
        $slider = $this->createWebsiteSlider();
        $banner = Slider::query()->create($this->sliderPayload(['status' => 11]));
        $otherShop = Slider::query()->create($this->sliderPayload(['tenant_id' => self::PHYSICAL_SHOP_ID]));

        $this->patchJson(route('sliders.edit'), ['ids' => [$slider->id, $banner->id]])
            ->assertUnprocessable();
        $this->patchJson(route('sliders.edit'), ['ids' => [$slider->id, $otherShop->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');

        $this->assertNull($slider->fresh()->numbering);
    }

    public function test_it_needs_the_update_permission_to_reorder(): void
    {
        $this->signInEmployeeWithPermission('view_sliders');
        $slider = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.edit'), ['ids' => [$slider->id]])
            ->assertForbidden();
    }

    public function test_editing_a_numbered_slider_keeps_working(): void
    {
        $this->signInEmployeeWithPermission('update_sliders');
        $slider = Slider::query()->create($this->sliderPayload(['heading' => 'Old heading', 'numbering' => 1]));
        Slider::query()->create($this->sliderPayload(['tenant_id' => self::PHYSICAL_SHOP_ID, 'numbering' => 1]));

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload(['heading' => 'New', 'numbering' => 1]))
            ->assertOk();
    }

    public function test_a_slider_can_get_its_own_picture_for_phones_and_lose_it_again(): void
    {
        $this->signInEmployeeWithPermission('update_sliders');
        $slider = $this->createWebsiteSlider();

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload(['mobile_image' => 'https://example.test/phone.jpg']))
            ->assertOk();
        $this->assertSame('https://example.test/phone.jpg', $slider->fresh()->mobile_image);

        $this->patchJson(route('sliders.update', $slider), $this->sliderPayload(['mobile_image' => null]))
            ->assertOk();
        $this->assertNull($slider->fresh()->mobile_image);
    }

    public function test_a_new_slider_keeps_its_picture_for_phones(): void
    {
        $this->signInEmployeeWithPermission('create_sliders');

        $this->postJson(route('sliders.store'), $this->sliderPayload(['mobile_image' => 'https://example.test/phone.jpg']))
            ->assertOk();

        $this->assertDatabaseHas('sliders', [
            'image' => 'https://example.test/slider.jpg',
            'mobile_image' => 'https://example.test/phone.jpg',
        ]);
    }

    public function test_it_refuses_a_mobile_picture_address_that_does_not_fit_the_column(): void
    {
        $this->signInEmployeeWithPermission('create_sliders');

        $this->postJson(route('sliders.store'), $this->sliderPayload(['mobile_image' => 'https://example.test/'.str_repeat('a', 255)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mobile_image');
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
