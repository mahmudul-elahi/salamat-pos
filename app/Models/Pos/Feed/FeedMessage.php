<?php

declare(strict_types=1);

namespace App\Models\Pos\Feed;

use App\Enums\FeedGroupEnum;
use App\Enums\FeedTypeEnum;
use App\Models\Common\BaseModel;
use App\Models\Tenant\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property FeedGroupEnum $group
 * @property FeedTypeEnum $type
 * @property int|null $tenant_id
 * @property int|null $actor_id
 */
class FeedMessage extends BaseModel
{
    #[\Override]
    protected $fillable = [
        'group',
        'type',
        'tenant_id',
        'actor_id',
        'title',
        'body',
        'amount',
        'direction',
        'subject_type',
        'subject_id',
        'data',
        'dedupe_key',
    ];

    #[\Override]
    protected $casts = [
        'group' => FeedGroupEnum::class,
        'type' => FeedTypeEnum::class,
        'amount' => 'float',
        'data' => 'array',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** The group as the app addresses it, e.g. "shop-5" or "history" */
    public function groupKey(): string
    {
        return $this->group === FeedGroupEnum::Shop ? 'shop-'.$this->tenant_id : $this->group->value;
    }
}
