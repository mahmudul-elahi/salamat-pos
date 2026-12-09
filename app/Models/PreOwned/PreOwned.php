<?php

declare(strict_types=1);

namespace App\Models\PreOwned;

use App\Helpers\Traits\RevalidatesFrontendTrait;
use App\Models\Common\BaseModel;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductVariant;
use Illuminate\Database\Eloquent\SoftDeletes;

class PreOwned extends BaseModel
{
    use RevalidatesFrontendTrait, SoftDeletes;

    protected $revalidationType = 'used-device';

    protected string $revalidationSlugField = 'product.slug';

    #[\Override]
    protected $fillable = [
        'product_id',
        'product_variant_id',
        'price',
        'booking_amount',
        'purchase_point',
        'is_sold',
        'serial_number',
        'battery_health',
        'discount_type',
        'discount_amount',
        'box',
        'charging_time',
        'official_service_warranty',
        'thumbnail_image',
        'description',
    ];

    #[\Override]
    public $casts = [
        'is_sold' => 'boolean',
        'box' => 'boolean',
    ];

    /**
     * Which of these serials (IMEIs) are used devices — any that ever had a
     * pre-owned listing, deleted ones included, since a delisted device is
     * still second-hand. Keyed by serial for isset() lookups.
     *
     * @param  iterable<string|null>  $serials
     * @return array<string, true>
     */
    public static function usedSerials(iterable $serials): array
    {
        $serials = array_values(array_unique(array_filter(
            is_array($serials) ? $serials : iterator_to_array($serials, false)
        )));

        if ($serials === []) {
            return [];
        }

        return static::withTrashed()
            ->whereIn('serial_number', $serials)
            ->pluck('serial_number')
            ->mapWithKeys(fn ($serial) => [(string) $serial => true])
            ->all();
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id', 'id');
    }

    public function attribute()
    {
        return $this->hasMany(PreOwnedAttribute::class, 'pre_owned_id', 'id');
    }

    public function images()
    {
        return $this->hasMany(PreOwnedImage::class, 'pre_owned_id', 'id');
    }

    public function cares()
    {
        return $this->hasMany(PreOwnedCare::class, 'pre_owned_id', 'id');
    }
}
