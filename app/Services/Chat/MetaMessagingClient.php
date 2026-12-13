<?php

namespace App\Services\Chat;

use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Messenger and Instagram use the same Send API; only their keys and addresses differ.
 */
abstract class MetaMessagingClient implements ChatChannelClient
{
    private const array MEDIA_TYPES = ['image', 'video', 'audio', 'document'];

    abstract protected function label(): string;

    abstract protected function accessToken(): ?string;

    abstract protected function apiUrl(): string;

    abstract protected function messagesUri(): string;

    public function isConfigured(): bool
    {
        return filled($this->accessToken());
    }

    public function deliver(ChatMessage $message): ?string
    {
        $response = $this->request('post', $this->messagesUri(), [
            'recipient' => ['id' => $message->conversation->external_id],
            'message' => in_array($message->type, self::MEDIA_TYPES, true)
                ? $this->attachmentPayload($message)
                : ['text' => $message->body ?? ''],
            ...($message->replyTo?->external_message_id
                ? ['reply_to' => ['mid' => $message->replyTo->external_message_id]]
                : []),
            ...$this->extraDeliveryFields(),
        ]);

        return $response['message_id'] ?? null;
    }

    public function downloadInboundMedia(ChatMessage $message): array
    {
        $response = Http::timeout(30)->get($message->media_url);

        if (! $response->successful()) {
            throw new GeneralException("Failed to download {$this->label()} media", 422);
        }

        return ['contents' => $response->body(), 'mime_type' => $response->header('Content-Type') ?: null];
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraDeliveryFields(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    protected function request(string $method, string $uri, array $payload = [], int $timeout = 20): array
    {
        $response = Http::timeout($timeout)
            ->acceptJson()
            ->withToken($this->accessToken())
            ->{$method}($this->apiUrl().$uri, $payload);

        if (! $response->successful()) {
            Log::error("{$this->label()} API error", [
                'uri' => $uri,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            throw new GeneralException($response->json('error.message') ?? "{$this->label()} API request failed", 422);
        }

        return $response->json() ?? [];
    }

    /**
     * @return array{attachment: array<string, mixed>}
     */
    private function attachmentPayload(ChatMessage $message): array
    {
        return [
            'attachment' => [
                // Meta calls a document a "file".
                'type' => $message->type === 'document' ? 'file' : $message->type,
                'payload' => ['url' => $message->media_url, 'is_reusable' => true],
            ],
        ];
    }
}
