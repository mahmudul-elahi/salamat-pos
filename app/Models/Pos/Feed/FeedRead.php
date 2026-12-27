<?php

declare(strict_types=1);

namespace App\Models\Pos\Feed;

use App\Models\Common\BaseModel;

class FeedRead extends BaseModel
{
    #[\Override]
    protected $fillable = [
        'user_id',
        'group_key',
        'last_read_id',
    ];

    #[\Override]
    protected $casts = [
        'last_read_id' => 'integer',
    ];
}
