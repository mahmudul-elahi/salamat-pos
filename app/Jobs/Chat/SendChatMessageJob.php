<?php

namespace App\Jobs\Chat;

use App\Events\Chat\ChatMessageUpdated;
use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatMessage;
use App\Services\Chat\ChatChannelRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendChatMessageJob implements ShouldQueue
{
    use Queueable;

    /**
     * Never repeated on its own: after a timeout the customer may already have the
     * message. The agent sees it as failed and decides whether to send it again.
     */
    public int $tries = 1;

    public function __construct(public int $messageId)
    {
        $this->onQueue('meta-message');
    }

    public function handle(ChatChannelRegistry $channels): void
    {
        $message = ChatMessage::query()->with(['conversation', 'replyTo'])->find($this->messageId);

        if (! $message || $message->status !== 'queued') {
            return;
        }

        $externalId = $channels->client($message->conversation->channel)->deliver($message);

        $message->update([
            'external_message_id' => $externalId,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        ChatMessageUpdated::dispatch($message);
    }

    public function failed(?Throwable $exception): void
    {
        $message = ChatMessage::query()->find($this->messageId);

        if (! $message || $message->status !== 'queued') {
            return;
        }

        $message->update([
            'status' => 'failed',
            'error_message' => $exception instanceof GeneralException
                ? $exception->getMessage()
                : 'The message could not be delivered. Please check the app before sending it again.',
        ]);

        ChatMessageUpdated::dispatch($message);
    }
}
