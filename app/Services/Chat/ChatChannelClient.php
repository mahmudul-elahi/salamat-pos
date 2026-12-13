<?php

namespace App\Services\Chat;

use App\Exceptions\GeneralException;
use App\Models\Pos\Chat\ChatMessage;

/**
 * What the inbox needs from a messaging app. To add another app, implement this
 * and list the class in ChatChannelRegistry.
 */
interface ChatChannelClient
{
    public function isConfigured(): bool;

    /**
     * Asks the app whether the saved keys still work.
     *
     * @throws GeneralException when they don't
     */
    public function checkConnection(): void;

    /**
     * Delivers a reply to the customer and returns the app's own id for it.
     *
     * @throws GeneralException
     */
    public function deliver(ChatMessage $message): ?string;

    /**
     * @return array{name: ?string, picture: ?string}
     *
     * @throws GeneralException
     */
    public function fetchCustomerProfile(string $externalId): array;

    /**
     * @return array{contents: string, mime_type: ?string}
     *
     * @throws GeneralException
     */
    public function downloadInboundMedia(ChatMessage $message): array;
}
