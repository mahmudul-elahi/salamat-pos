<?php

namespace App\Services\Chat;

use App\Events\Chat\ChatConversationUpdated;
use App\Events\Chat\ChatMessageReceived;
use App\Events\Chat\ChatMessageUpdated;
use App\Exceptions\GeneralException;
use App\Jobs\Chat\FetchCustomerProfileJob;
use App\Jobs\Chat\FetchInboundMediaJob;
use App\Jobs\Chat\SendChatMessageJob;
use App\Models\Pos\Chat\ChatConversation;
use App\Models\Pos\Chat\ChatConversationAssignment as AssignmentLog;
use App\Models\Pos\Chat\ChatMessage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChatService
{
    private const array STORED_MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    /**
     * A later report never turns a message back, such as "delivered" arriving after "read".
     *
     * @var array<string, int>
     */
    private const array STATUS_ORDER = ['queued' => 0, 'sent' => 1, 'failed' => 1, 'delivered' => 2, 'read' => 3];

    public function findOrCreateConversation(string $channel, string $externalId, ?string $profileName = null): ChatConversation
    {
        // Contacts are only linked by an agent (see attachContact), so that inbound
        // messages alone never fill the customer list.
        $conversation = ChatConversation::query()->firstOrCreate(
            ['external_id' => $channel === 'whatsapp' ? $this->normalizePhone($externalId) : $externalId],
            ['channel' => $channel, 'profile_name' => $profileName, 'status' => 'open', 'unread_count' => 0],
        );

        if ($profileName && $conversation->profile_name !== $profileName) {
            $conversation->update(['profile_name' => $profileName]);
        }

        if (! $profileName && $this->needsCustomerName($conversation)) {
            FetchCustomerProfileJob::dispatch($conversation->id)->afterCommit();
        }

        return $conversation;
    }

    /**
     * @throws GeneralException
     */
    public function attachContact(ChatConversation $conversation, int $contactId, User $actor): ChatConversation
    {
        $this->authorizeReply($conversation, $actor);

        $conversation->update(['contact_id' => $contactId]);

        return $conversation->fresh('contact');
    }

    /**
     * @param  array{id: ?string, type: string, body?: ?string, media_id?: ?string, media_url?: ?string, reply_to?: ?string, raw?: array<string, mixed>}  $payload
     */
    public function storeInboundMessage(ChatConversation $conversation, array $payload): ?ChatMessage
    {
        return DB::transaction(function () use ($conversation, $payload): ?ChatMessage {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            // Meta sends the same message again whenever our answer was slow.
            if ($this->isStored($payload['id'])) {
                return null;
            }

            $message = $this->createMessage($conversation, $payload, ['direction' => 'inbound', 'status' => 'received']);

            $conversation->update([
                'status' => $conversation->status === 'closed' ? 'open' : $conversation->status,
                'last_message_at' => now(),
                'last_customer_message_at' => now(),
                'unread_count' => $conversation->unread_count + 1,
            ]);

            if (in_array($message->type, self::STORED_MEDIA_TYPES, true) && ($message->media_id || $message->media_url)) {
                FetchInboundMediaJob::dispatch($message->id)->afterCommit();
            }

            ChatMessageReceived::dispatch($message);

            return $message;
        });
    }

    /**
     * Stores a reply that was written outside this inbox, such as in the Messenger app.
     * Meta reports our own replies the same way, so those are recognised and not added twice.
     *
     * @param  array{id: ?string, type: string, body?: ?string, media_id?: ?string, media_url?: ?string, reply_to?: ?string, raw?: array<string, mixed>}  $payload
     */
    public function storeEchoedReply(ChatConversation $conversation, array $payload): void
    {
        DB::transaction(function () use ($conversation, $payload): void {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if ($this->isStored($payload['id'])) {
                return;
            }

            $ownReply = $conversation->messages()
                ->where('direction', 'outbound')
                ->whereNull('external_message_id')
                ->where('type', $payload['type'])
                ->when($payload['type'] === 'text', fn ($query) => $query->where('body', $payload['body'] ?? null))
                ->where('status', 'queued')
                ->where('updated_at', '>=', now()->subMinutes(5))
                ->oldest('id')
                ->first();

            if ($ownReply) {
                $ownReply->update(['external_message_id' => $payload['id'], 'status' => 'sent', 'sent_at' => now()]);
                ChatMessageUpdated::dispatch($ownReply);

                return;
            }

            $message = $this->createMessage($conversation, $payload, [
                'direction' => 'outbound',
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            $conversation->update(['last_message_at' => now(), 'unread_count' => 0]);

            ChatMessageReceived::dispatch($message);
        });
    }

    /**
     * The customer took the message back, so its content may no longer be shown.
     */
    public function removeContent(string $externalMessageId): void
    {
        $message = ChatMessage::query()->where('external_message_id', $externalMessageId)->first();

        if (! $message) {
            return;
        }

        $message->update(['type' => 'deleted', 'body' => null, 'media_id' => null, 'media_url' => null, 'raw_payload' => null]);

        ChatMessageUpdated::dispatch($message);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $errors
     */
    public function updateMessageStatus(string $externalMessageId, string $status, ?array $errors = null): void
    {
        $message = ChatMessage::query()
            ->where('external_message_id', $externalMessageId)
            ->where('direction', 'outbound')
            ->first();

        if ($message) {
            $this->applyStatus($message, $status, $errors);
        }
    }

    public function markRepliesAsReadUntil(ChatConversation $conversation, Carbon $readAt): void
    {
        $conversation->messages()
            ->where('direction', 'outbound')
            ->whereIn('status', ['sent', 'delivered'])
            ->where('sent_at', '<=', $readAt)
            ->get()
            ->each(fn (ChatMessage $message) => $this->applyStatus($message, 'read'));
    }

    /**
     * @throws GeneralException
     */
    public function authorizeReply(ChatConversation $conversation, User $user): void
    {
        if ($user->isAppAdmin()) {
            return;
        }

        if ($conversation->assigned_agent_id !== $user->id) {
            throw new GeneralException('You are not assigned to this conversation', 403);
        }
    }

    public function isWithinSessionWindow(ChatConversation $conversation): bool
    {
        return $conversation->last_customer_message_at
            && $conversation->last_customer_message_at->diffInHours(now()) < 24;
    }

    /**
     * An agent who answers an unassigned conversation takes it over.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws GeneralException
     */
    public function sendMessage(ChatConversation $conversation, User $agent, array $data): ChatMessage
    {
        return DB::transaction(function () use ($conversation, $agent, $data): ChatMessage {
            $conversation->refresh();

            if ($conversation->assigned_agent_id === null && ! $agent->isAppAdmin() && $agent->can('claim_chat_conversations')) {
                $this->claim($conversation, $agent);
            }

            $this->authorizeReply($conversation, $agent);

            $type = $data['type'] ?? 'text';

            if ($type !== 'template') {
                $this->ensureSessionWindowIsOpen($conversation);
            }

            $message = $conversation->messages()->create([
                'reply_to_message_id' => $data['reply_to_message_id'] ?? null,
                'direction' => 'outbound',
                'type' => $type,
                'body' => $data['body'] ?? null,
                'template_name' => $data['template_name'] ?? null,
                'media_url' => $data['media_url'] ?? null,
                'media_mime_type' => $data['media_mime_type'] ?? null,
                'status' => 'queued',
                'sender_user_id' => $agent->id,
                'raw_payload' => $type === 'template' ? [
                    'language_code' => $data['language_code'] ?? 'en_US',
                    'body_params' => $data['body_params'] ?? [],
                ] : null,
            ]);

            $conversation->update(['last_message_at' => now(), 'unread_count' => 0]);

            SendChatMessageJob::dispatch($message->id)->afterCommit();
            ChatMessageReceived::dispatch($message);

            return $message->load(['sender:id,name', 'replyTo:id,direction,type,body']);
        });
    }

    /**
     * @throws GeneralException
     */
    public function retryMessage(ChatMessage $message, User $agent): ChatMessage
    {
        $this->authorizeReply($message->conversation, $agent);

        if ($message->type !== 'template') {
            $this->ensureSessionWindowIsOpen($message->conversation);
        }

        $isRetried = ChatMessage::query()
            ->whereKey($message->id)
            ->where('direction', 'outbound')
            ->where('status', 'failed')
            ->update(['status' => 'queued', 'error_code' => null, 'error_message' => null]);

        if (! $isRetried) {
            throw new GeneralException('Only a message that failed can be sent again', 422);
        }

        SendChatMessageJob::dispatch($message->id);

        return $message->refresh()->load(['sender:id,name', 'replyTo:id,direction,type,body'])->unsetRelation('conversation');
    }

    public function markAsRead(ChatConversation $conversation): void
    {
        $conversation->update(['unread_count' => 0]);
    }

    /**
     * @throws GeneralException
     */
    public function claim(ChatConversation $conversation, User $agent): ChatConversation
    {
        $isClaimed = ChatConversation::query()
            ->whereKey($conversation->id)
            ->when(! $agent->isAppAdmin(), fn ($query) => $query->where(
                fn ($query) => $query->whereNull('assigned_agent_id')->orWhere('assigned_agent_id', $agent->id)
            ))
            ->update(['assigned_agent_id' => $agent->id, 'updated_at' => now()]);

        if (! $isClaimed) {
            throw new GeneralException('This conversation is already assigned to another agent', 409);
        }

        $conversation->refresh();

        $this->logAssignment($conversation, $agent->id, 'claimed', $agent->id);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function assign(ChatConversation $conversation, int $agentId, User $actor): ChatConversation
    {
        if (! $actor->isAppAdmin()) {
            throw new GeneralException('Only admins can assign conversations', 403);
        }

        $conversation->update(['assigned_agent_id' => $agentId]);

        $this->logAssignment($conversation, $agentId, 'assigned', $actor->id);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function reassign(ChatConversation $conversation, int $agentId, User $actor): ChatConversation
    {
        if ($actor->id !== $conversation->assigned_agent_id && ! $actor->isAppAdmin()) {
            throw new GeneralException('Only the assigned agent or an admin can reassign this conversation', 403);
        }

        $conversation->update(['assigned_agent_id' => $agentId]);

        $this->logAssignment($conversation, $agentId, 'reassigned', $actor->id);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function close(ChatConversation $conversation, User $actor): ChatConversation
    {
        $this->authorizeReply($conversation, $actor);

        $conversation->update(['status' => 'closed']);

        $this->logAssignment($conversation, $conversation->assigned_agent_id, 'closed', $actor->id);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function reopen(ChatConversation $conversation, User $actor): ChatConversation
    {
        $conversation->update(['status' => 'open']);

        $this->logAssignment($conversation, $conversation->assigned_agent_id, 'reopened', $actor->id);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function assignTeam(ChatConversation $conversation, int $teamId, User $actor): ChatConversation
    {
        if (! $actor->isAppAdmin()) {
            throw new GeneralException('Only admins can assign a team to this conversation', 403);
        }

        $conversation->update(['assigned_team_id' => $teamId]);

        return $this->announce($conversation);
    }

    /**
     * @throws GeneralException
     */
    public function setPriority(ChatConversation $conversation, ?string $priority, User $actor): ChatConversation
    {
        $this->authorizeReply($conversation, $actor);

        $conversation->update(['priority' => $priority]);

        return $conversation;
    }

    /**
     * @throws GeneralException
     */
    public function syncLabels(ChatConversation $conversation, array $labelIds, User $actor): ChatConversation
    {
        $this->authorizeReply($conversation, $actor);

        $conversation->labels()->sync($labelIds);

        return $conversation;
    }

    /**
     * Shows the change to everybody who has the inbox open.
     */
    private function announce(ChatConversation $conversation): ChatConversation
    {
        $conversation->load(['assignedAgent:id,name', 'assignedTeam:id,name,icon']);

        ChatConversationUpdated::dispatch($conversation);

        return $conversation;
    }

    /**
     * @throws GeneralException
     */
    private function ensureSessionWindowIsOpen(ChatConversation $conversation): void
    {
        if ($this->isWithinSessionWindow($conversation)) {
            return;
        }

        throw new GeneralException(
            $conversation->channel === 'whatsapp'
                ? 'The 24-hour customer service window is closed. Send a template message to reopen this conversation.'
                : 'The 24-hour messaging window is closed. The customer needs to message you again before you can reply.',
            422
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $attributes
     */
    private function createMessage(ChatConversation $conversation, array $payload, array $attributes): ChatMessage
    {
        return $conversation->messages()->create([
            'external_message_id' => $payload['id'],
            'reply_to_message_id' => empty($payload['reply_to'])
                ? null
                : $conversation->messages()->where('external_message_id', $payload['reply_to'])->value('id'),
            'type' => $payload['type'],
            'body' => $payload['body'] ?? null,
            'media_id' => $payload['media_id'] ?? null,
            'media_url' => $payload['media_url'] ?? null,
            'raw_payload' => $payload['raw'] ?? null,
            ...$attributes,
        ]);
    }

    private function isStored(?string $externalMessageId): bool
    {
        return $externalMessageId !== null
            && ChatMessage::query()->where('external_message_id', $externalMessageId)->exists();
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $errors
     */
    private function applyStatus(ChatMessage $message, string $status, ?array $errors = null): void
    {
        if ((self::STATUS_ORDER[$status] ?? -1) < (self::STATUS_ORDER[$message->status] ?? 0)) {
            return;
        }

        $message->update([
            'status' => $status,
            'error_code' => $errors[0]['code'] ?? $message->error_code,
            'error_message' => $errors[0]['message'] ?? $errors[0]['title'] ?? $message->error_message,
            ...match ($status) {
                'delivered' => ['delivered_at' => now()],
                'read' => ['read_at' => now()],
                default => [],
            },
        ]);

        ChatMessageUpdated::dispatch($message);
    }

    /**
     * Asks at most once a day, because Meta refuses the name for many customers.
     */
    private function needsCustomerName(ChatConversation $conversation): bool
    {
        $hasName = $conversation->profile_name && ! str_contains($conversation->profile_name, ' User #');

        return ! $hasName && Cache::add("chat-profile-lookup:{$conversation->id}", true, now()->addDay());
    }

    private function logAssignment(ChatConversation $conversation, ?int $agentId, string $action, ?int $performedBy): void
    {
        AssignmentLog::query()->create([
            'conversation_id' => $conversation->id,
            'agent_id' => $agentId,
            'action' => $action,
            'performed_by' => $performedBy,
        ]);
    }

    private function normalizePhone(string $phone): string
    {
        return preg_replace('/[^0-9]/', '', $phone);
    }
}
