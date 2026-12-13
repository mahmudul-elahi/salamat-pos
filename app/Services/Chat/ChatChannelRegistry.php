<?php

namespace App\Services\Chat;

use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatConversation;
use App\Services\Instagram\InstagramApiService;
use App\Services\Messenger\MessengerApiService;
use App\Services\WhatsApp\WhatsAppCloudApiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ChatChannelRegistry
{
    /**
     * @var array<string, class-string<ChatChannelClient>>
     */
    private const array CLIENTS = [
        'whatsapp' => WhatsAppCloudApiService::class,
        'messenger' => MessengerApiService::class,
        'instagram' => InstagramApiService::class,
    ];

    private const int CONNECTION_CACHE_MINUTES = 10;

    /**
     * @throws GeneralException
     */
    public function client(string $channel): ChatChannelClient
    {
        if (! isset(self::CLIENTS[$channel])) {
            throw new GeneralException("Unknown chat channel: {$channel}", 422);
        }

        return resolve(self::CLIENTS[$channel]);
    }

    /**
     * @return array<int, array{key: string, unread_conversations: int, last_customer_message_at: ?string, connection: array{status: string, error: ?string}}>
     */
    public function summary(): array
    {
        $totals = ChatConversation::query()
            ->toBase()
            ->selectRaw('channel, sum(case when unread_count > 0 then 1 else 0 end) as unread, max(last_customer_message_at) as last_customer_message_at')
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        return array_map(function (string $channel) use ($totals): array {
            $lastMessageAt = $totals->get($channel)?->last_customer_message_at;

            return [
                'key' => $channel,
                'unread_conversations' => (int) ($totals->get($channel)->unread ?? 0),
                'last_customer_message_at' => $lastMessageAt ? Carbon::parse($lastMessageAt)->toJSON() : null,
                'connection' => $this->connection($channel),
            ];
        }, array_keys(self::CLIENTS));
    }

    /**
     * @return array{status: 'connected'|'disconnected'|'not_configured'|'unknown', error: ?string}
     */
    private function connection(string $channel): array
    {
        return Cache::remember(
            "chat-channel-connection:{$channel}",
            now()->addMinutes(self::CONNECTION_CACHE_MINUTES),
            function () use ($channel): array {
                $client = $this->client($channel);

                if (! $client->isConfigured()) {
                    return ['status' => 'not_configured', 'error' => null];
                }

                try {
                    $client->checkConnection();
                } catch (GeneralException $exception) {
                    return ['status' => 'disconnected', 'error' => $exception->getMessage()];
                } catch (Throwable $exception) {
                    report($exception);

                    return ['status' => 'unknown', 'error' => null];
                }

                return ['status' => 'connected', 'error' => null];
            }
        );
    }
}
