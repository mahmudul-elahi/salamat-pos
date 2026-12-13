<?php

namespace App\Services\Instagram;

use App\Services\Chat\MetaMessagingClient;

class InstagramApiService extends MetaMessagingClient
{
    public function isConfigured(): bool
    {
        return parent::isConfigured() && filled($this->accountId());
    }

    public function checkConnection(): void
    {
        $this->request('get', "/{$this->accountId()}", ['fields' => 'id'], timeout: 8);
    }

    public function fetchCustomerProfile(string $externalId): array
    {
        $profile = $this->request('get', "/{$externalId}", ['fields' => 'name,username,profile_pic']);

        return [
            'name' => ($profile['name'] ?? null) ?: ($profile['username'] ?? null),
            'picture' => $profile['profile_pic'] ?? null,
        ];
    }

    protected function label(): string
    {
        return 'Instagram';
    }

    protected function accessToken(): ?string
    {
        return config('services.instagram.access_token');
    }

    protected function apiUrl(): string
    {
        return rtrim(config('services.instagram.base_url'), '/').'/'.config('services.instagram.graph_api_version');
    }

    protected function messagesUri(): string
    {
        return "/{$this->accountId()}/messages";
    }

    private function accountId(): ?string
    {
        return config('services.instagram.account_id');
    }
}
