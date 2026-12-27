<?php

declare(strict_types=1);

namespace App\Models\Pos\Feed;

use App\Enums\FeedGroupEnum;
use App\Enums\FeedTypeEnum;
use App\Models\Common\BaseModel;
use App\Models\Tenant\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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

    /** The group as the app addresses it, e.g. "shop" or "history" */
    public function groupKey(): string
    {
        return $this->group->value;
    }

    /**
     * Messages where every word is in the text, the employee's name or the shop's name.
     *
     * @param  Builder<FeedMessage>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', $search, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            // Looked up first, so a long history is not joined with two more tables.
            $actors = User::withTrashed()->where('name', 'like', $like)->pluck('id');
            $shops = Tenant::query()->where('name', 'like', $like)->pluck('id');

            $query->where(fn (Builder $match) => $match
                ->where('title', 'like', $like)
                ->orWhere('body', 'like', $like)
                ->orWhereIn('actor_id', $actors)
                ->orWhereIn('tenant_id', $shops));
        }
    }
}
