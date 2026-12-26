<?php

namespace App\Models\Ecommerce\Offer;

use App\Helpers\Traits\RevalidatesFrontendTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Offer extends Model
{
    use RevalidatesFrontendTrait;

    protected string $revalidationType = 'offer';

    #[\Override]
    protected $fillable = [
        'title',
        'slug',
        'description',
        'banner',
        'mobile_banner',
        'type',
        'start_at',
        'end_at',
        'priority',
        'is_active',
        'show_on_slider',
    ];

    #[\Override]
    protected $casts = [
        'show_on_slider' => 'boolean',
    ];

    public static function boot()
    {
        parent::boot();

        static::creating(function ($offer) {
            $baseSlug = Str::slug($offer->title);
            $slug = $baseSlug;
            $i = 1;
            while (self::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$i;
                $i++;
            }
            $offer->slug = $slug;
        });
    }

    public function products()
    {
        return $this->hasMany(OfferProduct::class);
    }
}
