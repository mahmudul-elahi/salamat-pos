<?php

namespace App\Models\Ecommerce\Order;

use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductCare;
use App\Models\Pos\Product\ProductVariant;
use App\Models\PreOwned\PreOwned;
use App\Models\PreOwned\PreOwnedCare;
use App\Models\Product\GiftProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderList extends Model
{
    // The table has always had a deleted_at column but no trait to use it.
    // Removing a line from a placed order is the first thing that deletes one,
    // and that history is worth keeping — a customer disputing what they were
    // charged for shouldn't run into a row that simply vanished. Safe to add
    // now: no row has ever been soft-deleted, so nothing disappears from any
    // existing query.
    use SoftDeletes;

    #[\Override]
    protected $fillable = [
        'order_id',
        'product_id',
        'pre_owned_id',
        'product_price',
        'final_price',
        'discount_type',
        'discount_value',
        'discount_amount',
        'discount_total',
        'quantity',
        'purchase_point',
        'status',
        'product_variant_id',
        'pre_owned_id',
        'gift_product_id',
        'gift_product_variant_id',
        'product_care_id',
        'pre_owned_care_id',
    ];

    /**
     * The discount of one unit in taka. Storefront lines with type "percent" hold the percentage
     * in discount_amount (50 = 50%). Lines saved from the old POS edit page hold the percentage in
     * discount_value and taka in discount_amount; a few older ones are only recognisable by an
     * amount over 100.
     */
    public function unitDiscount(): float
    {
        $amount = (float) $this->discount_amount;

        if ($this->discount_type === 'percent' && $amount <= 100 && (float) $this->discount_value <= 0) {
            return round((float) $this->product_price * $amount / 100, 2);
        }

        return $amount;
    }

    /**
     * The discount of the whole line in taka.
     */
    public function discountValue(): float
    {
        return $this->unitDiscount() * (int) $this->quantity;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Includes deleted products, so records made before the deletion keep their name.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Includes deleted variants, so records made before the deletion keep their name.
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    public function preOwned(): BelongsTo
    {
        return $this->belongsTo(PreOwned::class, 'pre_owned_id');
    }

    public function giftProductVariant()
    {
        return $this->belongsTo(GiftProductVariant::class, 'gift_product_variant_id', 'id');
    }

    public function productCare()
    {
        return $this->belongsTo(ProductCare::class, 'product_care_id', 'id');
    }

    public function preOwnedCare()
    {
        return $this->belongsTo(PreOwnedCare::class, 'pre_owned_care_id', 'id');
    }
}
