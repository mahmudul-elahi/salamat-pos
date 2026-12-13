<?php

namespace App\Services\Messenger;

use App\Services\Chat\MetaMessagingClient;

class MessengerApiService extends MetaMessagingClient
{
    public function checkConnection(): void
    {
        $this->request('get', '/me', ['fields' => 'id'], timeout: 8);
    }

    public function fetchCustomerProfile(string $externalId): array
    {
        $profile = $this->request('get', "/{$externalId}", ['fields' => 'first_name,last_name,profile_pic']);

        return [
            'name' => trim(($profile['first_name'] ?? '').' '.($profile['last_name'] ?? '')) ?: null,
            'picture' => $profile['profile_pic'] ?? null,
        ];
    }

    protected function label(): string
    {
        return 'Messenger';
    }

    protected function accessToken(): ?string
    {
        return config('services.messenger.page_access_token');
    }

    protected function apiUrl(): string
    {
        return rtrim(config('services.messenger.base_url'), '/').'/'.config('services.messenger.graph_api_version');
    }

    protected function messagesUri(): string
    {
        return '/me/messages';
    }

    protected function extraDeliveryFields(): array
    {
        return ['messaging_type' => 'RESPONSE'];
    }
}
