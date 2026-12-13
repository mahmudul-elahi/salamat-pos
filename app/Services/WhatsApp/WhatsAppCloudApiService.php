<?php

namespace App\Services\WhatsApp;

use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatMessage;
use App\Services\Chat\ChatChannelClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppCloudApiService implements ChatChannelClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.whatsapp.access_token')) && filled($this->phoneNumberId());
    }

    public function checkConnection(): void
    {
        $this->request('get', "/{$this->phoneNumberId()}", ['fields' => 'id'], timeout: 8);
    }

    public function deliver(ChatMessage $message): ?string
    {
        $response = $this->request('post', "/{$this->phoneNumberId()}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $message->conversation->external_id,
            'type' => $message->type,
            $message->type => match ($message->type) {
                'template' => $this->templatePayload($message),
                'image', 'video', 'audio', 'document' => $this->mediaPayload($message),
                default => ['preview_url' => false, 'body' => $message->body ?? ''],
            },
            ...($message->replyTo?->external_message_id
                ? ['context' => ['message_id' => $message->replyTo->external_message_id]]
                : []),
        ]);

        return $response['messages'][0]['id'] ?? null;
    }

    /**
     * WhatsApp sends the customer's name along with every message, so there is nothing to look up.
     */
    public function fetchCustomerProfile(string $externalId): array
    {
        return ['name' => null, 'picture' => null];
    }

    public function downloadInboundMedia(ChatMessage $message): array
    {
        $media = $this->request('get', "/{$message->media_id}");

        $response = Http::timeout(30)
            ->withToken(config('services.whatsapp.access_token'))
            ->get($media['url']);

        if (! $response->successful()) {
            throw new GeneralException('Failed to download WhatsApp media', 422);
        }

        return ['contents' => $response->body(), 'mime_type' => $media['mime_type'] ?? null];
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws GeneralException
     */
    public function fetchTemplates(): array
    {
        $businessAccountId = config('services.whatsapp.business_account_id');

        return $this->request('get', "/{$businessAccountId}/message_templates")['data'] ?? [];
    }

    private function phoneNumberId(): ?string
    {
        return config('services.whatsapp.phone_number_id');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    private function request(string $method, string $uri, array $payload = [], int $timeout = 20): array
    {
        $response = Http::timeout($timeout)
            ->acceptJson()
            ->withToken(config('services.whatsapp.access_token'))
            ->{$method}(rtrim(config('services.whatsapp.base_url'), '/').'/'.config('services.whatsapp.graph_api_version').$uri, $payload);

        if (! $response->successful()) {
            Log::error('WhatsApp Cloud API error', [
                'uri' => $uri,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            throw new GeneralException($response->json('error.message') ?? 'WhatsApp Cloud API request failed', 422);
        }

        return $response->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function templatePayload(ChatMessage $message): array
    {
        $bodyParams = $message->raw_payload['body_params'] ?? [];

        return [
            'name' => $message->template_name,
            'language' => ['code' => $message->raw_payload['language_code'] ?? 'en_US'],
            ...($bodyParams === [] ? [] : ['components' => [[
                'type' => 'body',
                'parameters' => array_map(fn ($param): array => ['type' => 'text', 'text' => (string) $param], $bodyParams),
            ]]]),
        ];
    }

    /**
     * @return array{link: ?string, caption?: string}
     */
    private function mediaPayload(ChatMessage $message): array
    {
        return [
            'link' => $message->media_url,
            ...($message->body && $message->type !== 'audio' ? ['caption' => $message->body] : []),
        ];
    }
}
