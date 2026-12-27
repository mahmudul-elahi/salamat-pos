<?php

declare(strict_types=1);

namespace App\Http\Resources\Pos\Feed;

use App\Models\Pos\Feed\FeedMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeedMessage
 */
class FeedMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group' => $this->groupKey(),
            'type' => $this->type->value,
            'title' => $this->title,
            'body' => $this->body,
            'amount' => $this->amount,
            'direction' => $this->direction,
            'shop' => $this->tenant?->only(['id', 'name']),
            'actor' => $this->actor ? [...$this->actor->only(['id', 'name']), 'photo' => $this->actor->profile_picture] : null,
            'data' => $this->data ?? (object) [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
