<?php

declare(strict_types=1);

namespace App\Events\Feed;

use App\Enums\FeedGroupEnum;
use App\Models\Pos\Feed\FeedMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Only says that there is something new. The app then asks the API for it, which
 * leaves out what this person's role may not see.
 */
class FeedMessagePosted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public FeedMessage $message) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            $this->message->group === FeedGroupEnum::History
                ? new PrivateChannel('feed.history')
                : new PrivateChannel('feed.shop.'.$this->message->tenant_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'feed.posted';
    }

    /**
     * @return array{id: int, group: string}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'group' => $this->message->groupKey(),
        ];
    }
}
