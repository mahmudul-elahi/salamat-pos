<?php

namespace App\Services\Chat;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Turns Meta's webhook events into inbox messages. WhatsApp has its own format;
 * Messenger and Instagram share one.
 */
class MetaWebhookProcessor
{
    public function __construct(private readonly ChatService $service) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(array $payload): void
    {
        $entries = $payload['entry'] ?? [];

        match ($payload['object'] ?? null) {
            'whatsapp_business_account' => $this->processWhatsApp($entries),
            'page' => $this->processMessaging('messenger', $entries),
            'instagram' => $this->processMessaging('instagram', $entries),
            default => Log::info('Meta webhook: unhandled object type', ['object' => $payload['object'] ?? null]),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function processWhatsApp(array $entries): void
    {
        foreach (collect($entries)->flatMap(fn (array $entry): array => $entry['changes'] ?? []) as $change) {
            $value = $change['value'] ?? [];
            $names = collect($value['contacts'] ?? [])->pluck('profile.name', 'wa_id');

            foreach ($value['messages'] ?? [] as $message) {
                if (empty($message['from'])) {
                    continue;
                }

                $conversation = $this->service->findOrCreateConversation('whatsapp', $message['from'], $names->get($message['from']));
                $this->service->storeInboundMessage($conversation, $this->readWhatsAppMessage($message));
            }

            foreach ($value['statuses'] ?? [] as $status) {
                $this->service->updateMessageStatus($status['id'] ?? '', $status['status'] ?? 'sent', $status['errors'] ?? null);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function readWhatsAppMessage(array $message): array
    {
        $type = $message['type'] ?? 'unsupported';
        $content = $message[$type] ?? [];

        return [
            'id' => $message['id'] ?? null,
            'type' => in_array($type, ['button', 'interactive'], true) ? 'text' : $type,
            'body' => match ($type) {
                'text' => $content['body'] ?? null,
                'button' => $content['text'] ?? null,
                'interactive' => $content['button_reply']['title'] ?? $content['list_reply']['title'] ?? null,
                'reaction' => $content['emoji'] ?? null,
                'location' => trim(($content['name'] ?? '').' '.($content['address'] ?? '')) ?: null,
                'document' => $content['caption'] ?? $content['filename'] ?? null,
                default => $content['caption'] ?? null,
            },
            'media_id' => $content['id'] ?? null,
            'media_url' => $type === 'location' && isset($content['latitude'], $content['longitude'])
                ? "https://www.google.com/maps?q={$content['latitude']},{$content['longitude']}"
                : null,
            'reply_to' => $message['context']['id'] ?? $content['message_id'] ?? null,
            'raw' => $message,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function processMessaging(string $channel, array $entries): void
    {
        foreach (collect($entries)->flatMap(fn (array $entry): array => $entry['messaging'] ?? []) as $event) {
            $isEcho = (bool) ($event['message']['is_echo'] ?? false);
            $customerId = $isEcho ? ($event['recipient']['id'] ?? null) : ($event['sender']['id'] ?? null);

            if (! $customerId) {
                continue;
            }

            match (true) {
                isset($event['message']) => $this->processMessage($channel, $customerId, $event['message'], $isEcho),
                isset($event['delivery']) => $this->processDelivery($event['delivery']),
                isset($event['read']) => $this->processRead($channel, $customerId, $event['read']),
                default => null,
            };
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function processMessage(string $channel, string $customerId, array $message, bool $isEcho): void
    {
        if ($message['is_deleted'] ?? false) {
            $this->service->removeContent($message['mid'] ?? '');

            return;
        }

        $conversation = $this->service->findOrCreateConversation($channel, $customerId);

        foreach ($this->readMessagingParts($message) as $part) {
            $isEcho
                ? $this->service->storeEchoedReply($conversation, $part)
                : $this->service->storeInboundMessage($conversation, $part);
        }
    }

    /**
     * One event can hold a text and several files. Every file becomes its own message;
     * the text stays with the first one.
     *
     * @param  array<string, mixed>  $message
     * @return array<int, array<string, mixed>>
     */
    private function readMessagingParts(array $message): array
    {
        $id = $message['mid'] ?? null;
        $text = $message['text'] ?? null;
        $shared = ['reply_to' => $message['reply_to']['mid'] ?? null, 'raw' => $message];

        // A "fallback" is only the preview of a link that is already in the text.
        $attachments = collect($message['attachments'] ?? [])
            ->reject(fn (array $attachment): bool => $text && ($attachment['type'] ?? null) === 'fallback')
            ->values();

        if ($attachments->isEmpty()) {
            return [['id' => $id, 'type' => filled($text) ? 'text' : 'unsupported', 'body' => $text, ...$shared]];
        }

        return $attachments->map(fn (array $attachment, int $index): array => [
            'id' => $id && $index > 0 ? "{$id}#{$index}" : $id,
            'type' => match ($attachment['type'] ?? 'unsupported') {
                'file' => 'document',
                'unsupported_type' => 'unsupported',
                default => $attachment['type'] ?? 'unsupported',
            },
            'body' => $index === 0 ? ($text ?? $attachment['payload']['title'] ?? $attachment['title'] ?? null) : null,
            'media_url' => $attachment['payload']['url'] ?? $attachment['url'] ?? null,
            ...$shared,
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $delivery
     */
    private function processDelivery(array $delivery): void
    {
        foreach ($delivery['mids'] ?? [] as $messageId) {
            $this->service->updateMessageStatus($messageId, 'delivered');
        }
    }

    /**
     * Messenger says up to what time everything was read, Instagram names the message.
     *
     * @param  array<string, mixed>  $read
     */
    private function processRead(string $channel, string $customerId, array $read): void
    {
        if (isset($read['mid'])) {
            $this->service->updateMessageStatus($read['mid'], 'read');
        }

        if (isset($read['watermark'])) {
            $this->service->markRepliesAsReadUntil(
                $this->service->findOrCreateConversation($channel, $customerId),
                Carbon::createFromTimestampMs($read['watermark'], config('app.timezone'))
            );
        }
    }
}
