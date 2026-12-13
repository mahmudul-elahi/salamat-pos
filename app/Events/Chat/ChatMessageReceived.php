<?php

namespace App\Events\Chat;

use App\Models\Pos\Chat\ChatMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A new message in a conversation, from the customer or from an agent.
 */
class ChatMessageReceived implements ShouldBroadcast, ShouldDispatchAfterCommit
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
            new PrivateChannel('chat-inbox'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.received';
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
        $conversation = $this->message->conversation;

        return [
            'message' => [
                ...$this->message->only([
                    'id',
                    'conversation_id',
                    'reply_to_message_id',
                    'direction',
                    'type',
                    'body',
                    'media_url',
                    'media_mime_type',
                    'template_name',
                    'status',
                ]),
                'created_at' => $this->message->created_at?->toJSON(),
                'sender' => $this->message->sender?->only(['id', 'name']),
                'reply_to' => $this->message->replyTo?->only(['id', 'direction', 'type', 'body']),
            ],
            'conversation' => [
                ...$conversation->only([
                    'id',
                    'channel',
                    'external_id',
                    'profile_name',
                    'assigned_agent_id',
                    'status',
                    'priority',
                    'unread_count',
                ]),
                'last_message_at' => $conversation->last_message_at?->toJSON(),
                'last_customer_message_at' => $conversation->last_customer_message_at?->toJSON(),
                'contact' => $conversation->contact?->only(['id', 'name', 'phone', 'profile_picture']),
                'assigned_agent' => $conversation->assignedAgent?->only(['id', 'name']),
            ],
        ];
    }
}
