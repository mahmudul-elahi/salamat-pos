<?php

namespace App\Models\Pos\PurchaseReturn;

use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseReturnItem extends Model
{
    use SoftDeletes;

    protected $dates = ['deleted_at'];

    #[\Override]
    protected $fillable = [
        'purchase_return_id',
        'product_id',
        'product_variant_id',
        'purchase_id',
        'quantity',
        'unit_price',
        'serial_number',
        'note',
    ];

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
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
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class)->withTrashed();
    }
}
