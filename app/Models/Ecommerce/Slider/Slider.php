<?php

declare(strict_types=1);

namespace App\Models\Ecommerce\Slider;

use App\Helpers\Traits\RevalidatesFrontendTrait;
use App\Models\Common\BaseModel;
use App\Models\Tenant\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Slider extends BaseModel
{
    use RevalidatesFrontendTrait, SoftDeletes;

    /** `status` of a main (hero) slider; banners use 11. */
    public const int MAIN_SLIDER = 1;

    protected string $revalidationType = 'slider';

    #[\Override]
    protected $fillable = [
        'image',
        'mobile_image',
        'heading',
        'button_type',
        'banner_feature',
        'paragraph',
        'short_para',
        'url',
        'numbering',
        'status',
        'is_active',
        'tenant_id',
    ];

    #[\Override]
    public $casts = [
        'status' => 'integer',
        'button_type' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }
}
