<?php

declare(strict_types=1);

namespace App\Models\Pos\Feed;

use App\Models\Common\BaseModel;

/**
 * @property array<int, string>|null $muted_types
 * @property bool $push_enabled
 */
class FeedSetting extends BaseModel
{
    #[\Override]
    protected $fillable = [
        'user_id',
        'muted_types',
        'push_enabled',
    ];

    #[\Override]
    protected $attributes = [
        'push_enabled' => true,
    ];

    #[\Override]
    protected $casts = [
        'muted_types' => 'array',
        'push_enabled' => 'boolean',
    ];
}
