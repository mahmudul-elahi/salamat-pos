<?php

declare(strict_types=1);

namespace App\Events\Chat;

use App\Models\Pos\Chat\ChatMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ChatMessage $message) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('chat-conversation.'.$this->message->conversation_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.updated';
    }

    /**
     * ShouldBroadcast events queue their own broadcast job onto 'default'
     * unless told otherwise here - keep it on the same worker as the rest
     * of the Meta/chat pipeline instead.
     */
    public function broadcastQueue(): string
    {
        return 'meta-message';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'conversation_id' => $this->message->conversation_id,
            'type' => $this->message->type,
            'body' => $this->message->body,
            'media_url' => $this->message->media_url,
            'media_mime_type' => $this->message->media_mime_type,
            'status' => $this->message->status,
            'error_message' => $this->message->error_message,
        ];
    }
}
