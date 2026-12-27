<?php

declare(strict_types=1);

namespace App\Models\Pos\Feed;

use App\Models\Common\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedDevice extends BaseModel
{
    #[\Override]
    protected $fillable = [
        'user_id',
        'token',
        'token_hash',
        'platform',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
