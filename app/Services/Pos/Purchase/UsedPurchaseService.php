<?php

declare(strict_types=1);

namespace App\Services\Pos\Purchase;

use App\Exceptions\GeneralException;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductSerial;
use App\Models\PreOwned\PreOwned;
use App\Models\PreOwned\PreOwnedAttribute;
use App\Models\PreOwned\PreOwnedImage;

/**
 * The parts of a "used purchase" that the regular purchase flow doesn't do:
 * registering the device's IMEI when it's new to the system, and putting the
 * device up for sale on the website as a pre-owned listing. The purchase
 * itself (stock, serial status, bill) still goes through PurchaseService.
 */
class UsedPurchaseService
{
    /**
     * A used device usually has never been through the system, so its IMEI
     * isn't in product_serials yet — the regular purchase form needs a
     * separate "generate barcode" step for that. A device we sold earlier
     * and are buying back already has its row, which is reused as is.
     *
     * @throws GeneralException
     */
    public function registerSerial(array $data, ?int $tenantId): ProductSerial
    {
        $serial = ProductSerial::query()
            ->with(['product:id,product_name', 'variant.attributeValues'])
            ->where('serial_number', $data['serial_number'])
            ->first();

        if ($serial) {
            if ((int) $serial->product_variant_id !== (int) $data['product_variant_id']) {
                $registeredAs = trim(($serial->product?->product_name ?? 'another product').' '
                    .$serial->variant?->attributeValues->pluck('value')->implode('/'));

                throw new GeneralException(
                    "IMEI {$serial->serial_number} is already registered as {$registeredAs}. Choose that product and variant.",
                    400
                );
            }

            return $serial;
        }

        return ProductSerial::query()->create([
            'serial_number' => $data['serial_number'],
            'product_id' => $data['product_id'],
            'product_variant_id' => $data['product_variant_id'],
            'status' => 'generated',
            'max_retail_price' => $data['price'] ?? 0,
            'tenant_id' => $tenantId,
            'generated_by' => auth()->id(),
        ]);
    }

    /**
     * The purchase payload PurchaseService expects: one invoice, one item
     * per device, each bought at its own purchase price.
     *
     * @param  array<int, array<string, mixed>>  $devices
     */
    public function purchasePayload(array $data, array $devices, ?int $tenantId): array
    {
        $total = array_sum(array_map(fn (array $device) => (float) $device['purchase_price'], $devices));

        return [
            'tenant_id' => $tenantId,
            'contact_id' => $data['contact_id'] ?? null,
            'date' => $data['date'],
            'sub_total' => $total,
            'discount_type' => null,
            'discount_amount' => 0,
            'order_tax' => 0,
            'shipping_cost' => 0,
            'grand_total' => $total,
            'items' => array_map(fn (array $device) => [
                'product_id' => $device['product_id'],
                'variant_id' => $device['product_variant_id'],
                'serial_number' => $device['serial_number'],
                'quantity' => 1,
                'unit_price' => $device['purchase_price'],
                'note' => null,
            ], array_values($devices)),
        ];
    }

    /**
     * Lists the device on the website. pre_owneds.serial_number is unique
     * (soft-deleted rows included), so a device that was listed before — sold
     * and now bought back, or deleted — gets its old listing back, refreshed
     * and marked available again, instead of failing on the unique key.
     */
    public function listOnWebsite(array $data): PreOwned
    {
        $photos = array_values(array_filter($data['attachments'] ?? []));

        $preOwned = PreOwned::withTrashed()
            ->where('serial_number', $data['serial_number'])
            ->first() ?? new PreOwned(['serial_number' => $data['serial_number']]);

        $preOwned->fill([
            'product_id' => $data['product_id'],
            'product_variant_id' => $data['product_variant_id'],
            'price' => $data['price'],
            'booking_amount' => $data['booking_amount'] ?? null,
            'purchase_point' => $data['purchase_point'] ?? null,
            'battery_health' => $data['battery_health'] ?? null,
            'box' => (bool) ($data['box'] ?? false),
            'charging_time' => $data['charging_time'] ?? null,
            'official_service_warranty' => $data['official_service_warranty'] ?? null,
            'description' => $data['description'] ?? $preOwned->description,
            'thumbnail_image' => $photos[0]
                ?? $preOwned->thumbnail_image
                ?? Product::query()->whereKey($data['product_id'])->value('product_image'),
            'is_sold' => false,
            // A re-listed device starts without the old listing's discount.
            'discount_type' => null,
            'discount_amount' => 0,
        ]);
        $preOwned->deleted_at = null;
        $preOwned->save();

        $preOwned->attribute()->delete();
        foreach ($data['variant_attributes'] as $attribute) {
            PreOwnedAttribute::query()->create([
                'pre_owned_id' => $preOwned->id,
                'attribute_id' => $attribute['attribute_id'],
                'attribute_value_id' => $attribute['attribute_value_id'],
            ]);
        }

        // Keep an old listing's photos unless new ones were picked.
        if ($photos !== []) {
            $preOwned->images()->delete();
            foreach ($photos as $index => $photo) {
                PreOwnedImage::query()->create([
                    'pre_owned_id' => $preOwned->id,
                    'image' => $photo,
                    'is_primary' => $index === 0,
                ]);
            }
        }

        return $preOwned;
    }
}
