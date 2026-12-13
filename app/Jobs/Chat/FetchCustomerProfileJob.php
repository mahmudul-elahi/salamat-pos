<?php

namespace App\Jobs\Chat;

use App\Events\Chat\ChatConversationUpdated;
use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatConversation;
use App\Services\Chat\ChatChannelRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FetchCustomerProfileJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $conversationId)
    {
        $this->onQueue('meta-message');
    }

    public function handle(ChatChannelRegistry $channels): void
    {
        $conversation = ChatConversation::query()->with('contact')->find($this->conversationId);

        if (! $conversation) {
            return;
        }

        try {
            $profile = $channels->client($conversation->channel)->fetchCustomerProfile($conversation->external_id);
        } catch (GeneralException) {
            // Meta only shares names with approved apps. The inbox shows a general name instead.
            return;
        }

        if ($profile['picture'] && $conversation->contact && ! $conversation->contact->profile_picture) {
            $conversation->contact->update(['profile_picture' => $profile['picture']]);
        }

        if ($profile['name'] && $profile['name'] !== $conversation->profile_name) {
            $conversation->update(['profile_name' => $profile['name']]);

            ChatConversationUpdated::dispatch($conversation);
        }
    }
}
