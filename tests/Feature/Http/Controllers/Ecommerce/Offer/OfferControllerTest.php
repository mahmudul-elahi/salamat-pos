<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Ecommerce\Offer;

use App\Models\Ecommerce\Offer\Offer;
use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfferControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->createSchema();
    }

    public function test_ticking_show_on_slider_changes_only_that_and_refreshes_the_website(): void
    {
        $this->signInEmployeeWithPermission('update_offers');
        $offer = $this->createOffer();
        DB::table('offer_products')->insert(['offer_id' => $offer->id, 'product_id' => 5]);
        Http::fake();

        $this->patchJson(route('offers.update', $offer), ['show_on_slider' => true])->assertOk();

        $this->assertDatabaseHas('offers', ['id' => $offer->id, 'title' => 'Mega Deals', 'is_active' => 1, 'show_on_slider' => 1]);
        $this->assertDatabaseHas('offer_products', ['offer_id' => $offer->id, 'product_id' => 5]);
        Http::assertSent(fn (Request $request) => $request['type'] === 'offer');
    }

    public function test_unticking_show_on_slider_takes_the_offer_off(): void
    {
        $this->signInEmployeeWithPermission('update_offers');
        $offer = $this->createOffer(['show_on_slider' => true]);

        $this->patchJson(route('offers.update', $offer), ['show_on_slider' => false])->assertOk();

        $this->assertFalse($offer->fresh()->show_on_slider);
    }

    public function test_editing_an_offer_keeps_its_slider_choice(): void
    {
        $this->signInEmployeeWithPermission('update_offers');
        $offer = $this->createOffer(['show_on_slider' => true]);

        $this->patchJson(route('offers.update', $offer), ['title' => 'New title'])->assertOk();

        $this->assertTrue($offer->fresh()->show_on_slider);
    }

    public function test_it_rejects_an_invalid_slider_choice(): void
    {
        $this->signInEmployeeWithPermission('update_offers');

        $this->patchJson(route('offers.update', $this->createOffer()), ['show_on_slider' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('show_on_slider');
    }

    public function test_it_needs_the_update_permission(): void
    {
        $this->signInEmployeeWithPermission('view_offers');
        $offer = $this->createOffer();

        $this->patchJson(route('offers.update', $offer), ['show_on_slider' => true])->assertForbidden();

        $this->assertFalse($offer->fresh()->show_on_slider);
    }

    public function test_the_list_tells_which_offers_are_on_the_slider(): void
    {
        $this->signInEmployeeWithPermission('view_offers');
        $this->createOffer(['show_on_slider' => true]);
        $this->createOffer();

        $this->getJson(route('offers.index'))
            ->assertOk()
            ->assertJsonPath('data.*.show_on_slider', [false, true]);
    }

    public function test_an_offer_can_get_its_own_banner_for_phones_and_lose_it_again(): void
    {
        $this->signInEmployeeWithPermission('update_offers');
        $offer = $this->createOffer(['banner' => 'https://example.test/desktop.webp']);

        $this->patchJson(route('offers.update', $offer), ['mobile_banner' => 'https://example.test/phone.webp'])->assertOk();
        $this->assertDatabaseHas('offers', [
            'id' => $offer->id,
            'banner' => 'https://example.test/desktop.webp',
            'mobile_banner' => 'https://example.test/phone.webp',
        ]);

        $this->patchJson(route('offers.update', $offer), ['mobile_banner' => null])->assertOk();
        $this->assertNull($offer->fresh()->mobile_banner);
    }

    public function test_the_edit_form_gets_the_banner_for_phones(): void
    {
        $this->signInEmployeeWithPermission('view_offers');
        $offer = $this->createOffer(['mobile_banner' => 'https://example.test/phone.webp']);

        $this->getJson(route('offers.show', $offer))
            ->assertOk()
            ->assertJsonPath('mobile_banner', 'https://example.test/phone.webp');
    }

    public function test_a_new_offer_keeps_its_banner_for_phones(): void
    {
        Schema::create('products', fn (Blueprint $table) => $table->id());
        Schema::create('product_variants', fn (Blueprint $table) => $table->id());
        Schema::table('offer_products', function (Blueprint $table) {
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('discount_amount', 12)->nullable();
            $table->decimal('special_price', 12)->nullable();
        });
        DB::table('products')->insert(['id' => 5]);
        DB::table('product_variants')->insert(['id' => 9]);
        $this->signInEmployeeWithPermission('create_offers');

        $this->postJson(route('offers.store'), [
            'title' => 'Eid Deals',
            'type' => 'flash_sale',
            'start_at' => '2026-12-26 10:00',
            'end_at' => '2026-12-30 10:00',
            'is_active' => 1,
            'mobile_banner' => 'https://example.test/phone.webp',
            'products' => [['product_id' => 5, 'product_variant_id' => 9, 'discount_type' => 'fixed', 'discount_amount' => 100]],
        ])->assertOk();

        $this->assertDatabaseHas('offers', ['title' => 'Eid Deals', 'mobile_banner' => 'https://example.test/phone.webp']);
    }

    public function test_the_edit_form_gets_the_prices_a_selling_price_is_worked_out_from(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->softDeletes();
        });
        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->decimal('max_retail_price', 12)->nullable();
            $table->decimal('discount_fixed', 12)->nullable();
            $table->decimal('discount_percent', 5)->nullable();
            $table->softDeletes();
        });
        Schema::create('attribute_values', fn (Blueprint $table) => $table->id());
        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });
        Schema::table('offer_products', function (Blueprint $table) {
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('discount_amount', 12)->nullable();
        });
        $this->signInEmployeeWithPermission('view_offers');
        $offer = $this->createOffer();
        DB::table('products')->insert(['id' => 5]);
        DB::table('product_variants')->insert(['id' => 9, 'product_id' => 5]);
        DB::table('variant_prices')->insert(['product_variant_id' => 9, 'max_retail_price' => 2050, 'discount_fixed' => 250]);
        DB::table('offer_products')->insert(['offer_id' => $offer->id, 'product_id' => 5, 'product_variant_id' => 9, 'discount_type' => 'fixed', 'discount_amount' => 500]);

        $this->getJson(route('offers.show', $offer))
            ->assertOk()
            ->assertJsonPath('products.0.max_retail_price', 2050)
            ->assertJsonPath('products.0.price_without_offer', 1800);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOffer(array $overrides = []): Offer
    {
        return Offer::query()->create([
            'title' => 'Mega Deals',
            'type' => 'flash_sale',
            'start_at' => now()->subDay(),
            'end_at' => now()->addDay(),
            'is_active' => true,
            ...$overrides,
        ])->refresh();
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

        Sanctum::actingAs($employee);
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

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('banner')->nullable();
            $table->string('mobile_banner')->nullable();
            $table->string('type');
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_slider')->default(false);
            $table->timestamps();
        });

        Schema::create('offer_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });
    }
}
