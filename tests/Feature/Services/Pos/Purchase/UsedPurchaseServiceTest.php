<?php

namespace Tests\Feature\Services\Pos\Purchase;

use App\Exceptions\GeneralException;
use App\Models\Pos\Product\ProductSerial;
use App\Models\PreOwned\PreOwned;
use App\Services\Pos\Purchase\UsedPurchaseService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UsedPurchaseServiceTest extends TestCase
{
    private const int TENANT_ID = 7;

    private const string IMEI = '356789104512345';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('slug')->nullable();
            $table->string('product_image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            $table->string('value');
            $table->timestamps();
        });

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });

        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number')->unique();
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('status')->nullable();
            $table->decimal('max_retail_price', 12, 2)->default(0);
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('booking_amount', 15, 2)->nullable();
            $table->integer('purchase_point')->nullable();
            $table->boolean('is_sold')->default(false);
            $table->string('serial_number')->unique();
            $table->string('battery_health')->nullable();
            $table->string('discount_type')->nullable();
            $table->boolean('box')->default(false);
            $table->string('charging_time')->nullable();
            $table->string('official_service_warranty')->nullable();
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('thumbnail_image')->nullable();
            $table->longText('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pre_owned_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pre_owned_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });

        Schema::create('pre_owned_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pre_owned_id');
            $table->string('image');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        DB::table('products')->insert([
            ['id' => 1, 'product_name' => 'iPhone 13', 'slug' => 'iphone-13', 'product_image' => 'https://img/iphone-13.webp'],
            ['id' => 2, 'product_name' => 'iPhone 14', 'slug' => 'iphone-14', 'product_image' => null],
        ]);
        DB::table('product_variants')->insert([
            ['id' => 10, 'product_id' => 1, 'sku' => 'IP13-128'],
            ['id' => 20, 'product_id' => 2, 'sku' => 'IP14-128'],
        ]);
        DB::table('attribute_values')->insert([
            ['id' => 100, 'attribute_id' => 1, 'value' => 'Black'],
            ['id' => 200, 'attribute_id' => 2, 'value' => '128GB'],
        ]);
        DB::table('variant_attribute_values')->insert([
            ['product_variant_id' => 20, 'attribute_value_id' => 100],
            ['product_variant_id' => 20, 'attribute_value_id' => 200],
        ]);
    }

    public function test_a_new_imei_is_registered_for_the_chosen_variant(): void
    {
        $serial = app(UsedPurchaseService::class)->registerSerial($this->usedPurchase(), self::TENANT_ID);

        $this->assertSame(self::IMEI, $serial->serial_number);
        $this->assertSame(10, (int) $serial->product_variant_id);
        $this->assertSame('generated', $serial->status);
        $this->assertSame(self::TENANT_ID, (int) $serial->tenant_id);
        $this->assertSame(1, ProductSerial::query()->count());
    }

    public function test_a_bought_back_device_reuses_its_existing_imei(): void
    {
        $existing = $this->existingSerial(variantId: 10);

        $serial = app(UsedPurchaseService::class)->registerSerial($this->usedPurchase(), self::TENANT_ID);

        $this->assertSame($existing->id, $serial->id);
        $this->assertSame(1, ProductSerial::query()->count());
    }

    public function test_an_imei_registered_to_another_variant_is_refused_with_its_product_name(): void
    {
        $this->existingSerial(variantId: 20, productId: 2);

        try {
            app(UsedPurchaseService::class)->registerSerial($this->usedPurchase(), self::TENANT_ID);
            $this->fail('Expected the IMEI to be refused');
        } catch (GeneralException $exception) {
            $this->assertSame(400, $exception->getCode());
            $this->assertStringContainsString('iPhone 14 Black/128GB', $exception->getMessage());
        }
    }

    public function test_several_devices_become_one_purchase_with_an_item_each(): void
    {
        $devices = [
            $this->usedPurchase(),
            $this->usedPurchase(['product_id' => 2, 'product_variant_id' => 20, 'serial_number' => '351111111111111', 'purchase_price' => '55000.50']),
        ];

        $payload = app(UsedPurchaseService::class)->purchasePayload(['date' => '2026-12-09', 'contact_id' => 5], $devices, self::TENANT_ID);

        $this->assertSame(self::TENANT_ID, $payload['tenant_id']);
        $this->assertSame(5, $payload['contact_id']);
        $this->assertEquals(97000.50, $payload['sub_total']);
        $this->assertEquals(97000.50, $payload['grand_total']);
        $this->assertCount(2, $payload['items']);
        $this->assertSame([1, 1], array_column($payload['items'], 'quantity'));
        $this->assertSame([self::IMEI, '351111111111111'], array_column($payload['items'], 'serial_number'));
        $this->assertSame([10, 20], array_column($payload['items'], 'variant_id'));
        $this->assertEquals([42000, 55000.50], array_column($payload['items'], 'unit_price'));
    }

    public function test_the_device_is_listed_at_the_sale_price_with_its_attributes_and_photos(): void
    {
        $preOwned = app(UsedPurchaseService::class)->listOnWebsite($this->usedPurchase([
            'attachments' => ['https://img/front.jpg', 'https://img/back.jpg'],
        ]));

        $this->assertEquals(48500, $preOwned->price);
        $this->assertFalse($preOwned->is_sold);
        $this->assertTrue($preOwned->box);
        $this->assertSame('89', $preOwned->battery_health);
        $this->assertSame('https://img/front.jpg', $preOwned->thumbnail_image);
        $this->assertSame([100, 200], $preOwned->attribute()->orderBy('attribute_value_id')->pluck('attribute_value_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['https://img/front.jpg', 'https://img/back.jpg'], $preOwned->images()->orderBy('id')->pluck('image')->all());
        $this->assertTrue((bool) $preOwned->images()->where('image', 'https://img/front.jpg')->value('is_primary'));
    }

    public function test_battery_health_is_kept_without_its_percent_sign(): void
    {
        $device = new PreOwned(['battery_health' => '88% ']);

        $this->assertSame('88', $device->getAttributes()['battery_health']);
        $this->assertSame('n/a', (new PreOwned(['battery_health' => 'n/a']))->battery_health);
        $this->assertNull((new PreOwned(['battery_health' => null]))->battery_health);
        // Saved before the sign was taken off
        $this->assertSame('91', (new PreOwned)->setRawAttributes(['battery_health' => '91%'])->battery_health);
    }

    public function test_without_photos_the_listing_uses_the_product_image(): void
    {
        $preOwned = app(UsedPurchaseService::class)->listOnWebsite($this->usedPurchase());

        $this->assertSame('https://img/iphone-13.webp', $preOwned->thumbnail_image);
        $this->assertSame(0, $preOwned->images()->count());
    }

    public function test_a_sold_and_deleted_listing_for_the_same_imei_is_listed_again(): void
    {
        $old = PreOwned::query()->create([
            'product_id' => 1,
            'product_variant_id' => 10,
            'serial_number' => self::IMEI,
            'price' => 30000,
            'is_sold' => true,
            'discount_type' => 'fixed',
            'discount_amount' => 500,
            'thumbnail_image' => 'https://img/old.jpg',
        ]);
        $old->attribute()->create(['attribute_id' => 3, 'attribute_value_id' => 300]);
        $old->images()->create(['image' => 'https://img/old.jpg', 'is_primary' => true]);
        $old->delete();

        $preOwned = app(UsedPurchaseService::class)->listOnWebsite($this->usedPurchase());

        $this->assertSame($old->id, $preOwned->id);
        $this->assertSame(1, PreOwned::withTrashed()->count());
        $this->assertNull($preOwned->fresh()->deleted_at);
        $this->assertFalse($preOwned->fresh()->is_sold);
        $this->assertEquals(48500, $preOwned->fresh()->price);
        $this->assertNull($preOwned->fresh()->discount_type);
        $this->assertEquals(0, $preOwned->fresh()->discount_amount);
        // New attributes replace the old ones; old photos stay when none are picked.
        $this->assertSame([100, 200], $preOwned->attribute()->orderBy('attribute_value_id')->pluck('attribute_value_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['https://img/old.jpg'], $preOwned->images()->pluck('image')->all());
        $this->assertSame('https://img/old.jpg', $preOwned->fresh()->thumbnail_image);
    }

    public function test_used_serials_are_the_ones_with_a_pre_owned_listing_even_a_deleted_one(): void
    {
        PreOwned::query()->create(['product_id' => 1, 'serial_number' => 'LISTED', 'price' => 1]);
        PreOwned::query()->create(['product_id' => 1, 'serial_number' => 'DELISTED', 'price' => 1])->delete();

        $used = PreOwned::usedSerials(collect(['LISTED', 'DELISTED', 'BRAND-NEW', null, 'LISTED']));

        $this->assertSame(['DELISTED', 'LISTED'], collect(array_keys($used))->sort()->values()->all());
        $this->assertSame([], PreOwned::usedSerials([]));
    }

    public function test_the_barcode_label_says_used_only_for_used_devices(): void
    {
        $label = fn (bool $isUsed) => view('pdf.product-barcodes', ['barcodes' => [[
            'product_name' => 'iPhone 13', 'attribute_values' => 'Black/128GB', 'price' => 48500,
            'barcode' => '', 'serial_number' => self::IMEI, 'is_used' => $isUsed,
        ]]])->render();

        $this->assertStringContainsString('<span class="used-tag">USED</span>', $label(true));
        $this->assertStringNotContainsString('<span class="used-tag">', $label(false));
        $this->assertStringContainsString('MRP - 48,500.00', $label(true));
    }

    private function existingSerial(int $variantId, int $productId = 1): ProductSerial
    {
        return ProductSerial::query()->create([
            'serial_number' => self::IMEI,
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'status' => 'sale',
            'tenant_id' => 3,
        ]);
    }

    private function usedPurchase(array $overrides = []): array
    {
        return [
            'tenant_id' => self::TENANT_ID,
            'contact_id' => null,
            'date' => '2026-12-09',
            'product_id' => 1,
            'product_variant_id' => 10,
            'serial_number' => self::IMEI,
            'purchase_price' => 42000,
            'price' => 48500,
            'battery_health' => '89%',
            'booking_amount' => 2000,
            'purchase_point' => 100,
            'box' => '1',
            'charging_time' => '45',
            'official_service_warranty' => '3 months',
            'variant_attributes' => [
                ['attribute_id' => 1, 'attribute_value_id' => 100],
                ['attribute_id' => 2, 'attribute_value_id' => 200],
            ],
            ...$overrides,
        ];
    }
}
