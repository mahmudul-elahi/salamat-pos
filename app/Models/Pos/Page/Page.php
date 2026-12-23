<?php

namespace App\Models\Pos\Page;

use App\Helpers\Traits\RevalidatesFrontendTrait;
use App\Models\Common\BaseModel;
use App\Models\Pos\Seo\Seo;
use App\Models\Tenant\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Page extends BaseModel
{
    use RevalidatesFrontendTrait {
        revalidateFrontendCache as private revalidateWebsitePage;
    }
    use SoftDeletes;

    protected string $revalidationType = 'page-seo';

    #[\Override]
    protected $fillable = [
        'title',
        'slug',
        'description',
        'tags',
        'tenant_id',
        'primary_logo',
        'secondary_logo',
        'shop_banner',
        'info_banner',
    ];

    /**
     * Only TEKZO's pages are on the website that is told about changes; the other shops' pages are not.
     */
    public function revalidateFrontendCache(): void
    {
        if ($this->tenant?->slug === 'tekzo') {
            $this->revalidateWebsitePage();
        }
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(Seo::class, 'model', 'model_type', 'model_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
