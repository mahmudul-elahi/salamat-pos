<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Pos\Feed\FeedAccess;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('chat-conversation.{conversationId}', fn ($user) => (bool) $user);

Broadcast::channel('chat-inbox', fn ($user) => (bool) $user);

// The notification app: people only hear from the shops they work in.
Broadcast::channel('feed.history', function (User $user) {
    $access = resolve(FeedAccess::class);

    return $access->canUseApp($user) && $access->canSeeEveryEmployee($user);
});

Broadcast::channel('feed.shop.{shopId}', function (User $user, string $shopId) {
    $access = resolve(FeedAccess::class);

    return $access->canUseApp($user) && $access->shops($user)->contains('id', (int) $shopId);
});
