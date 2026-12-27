<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Enums\FeedTypeEnum;
use App\Events\Feed\FeedMessagePosted;
use App\Jobs\Feed\SendFeedPushJob;
use App\Models\Pos\Feed\FeedMessage;

class FeedPublisher
{
    public function __construct(private readonly FcmClient $fcm) {}

    /**
     * Save a message and tell the apps that are open, and the phones that are not.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function publish(FeedTypeEnum $type, array $attributes): ?FeedMessage
    {
        $attributes = ['group' => $type->group(), 'type' => $type, ...$attributes];

        $message = isset($attributes['dedupe_key'])
            ? FeedMessage::query()->createOrFirst(['dedupe_key' => $attributes['dedupe_key']], $attributes)
            : FeedMessage::query()->create($attributes);

        if (! $message->wasRecentlyCreated) {
            return null;
        }

        rescue(fn () => FeedMessagePosted::dispatch($message));

        if ($this->fcm->isConfigured() && $type !== FeedTypeEnum::Activity) {
            rescue(fn () => SendFeedPushJob::dispatch($message));
        }

        return $message;
    }
}
