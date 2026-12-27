<?php

declare(strict_types=1);

namespace App\Jobs\Feed;

use App\Models\Pos\Feed\FeedDevice;
use App\Models\Pos\Feed\FeedMessage;
use App\Models\Pos\Feed\FeedSetting;
use App\Services\Pos\Feed\FcmClient;
use App\Services\Pos\Feed\FeedAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendFeedPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** One try only: a second one would alert the people already reached again */
    public int $tries = 1;

    public function __construct(public FeedMessage $message) {}

    public function handle(FcmClient $fcm, FeedAccess $access): void
    {
        $settings = FeedSetting::query()->get()->keyBy('user_id');

        FeedDevice::query()->with('user')->get()
            ->filter(function (FeedDevice $device) use ($access, $settings): bool {
                $user = $device->user;
                $setting = $settings->get($device->user_id);

                return $user
                    && $user->getAttribute('status') === 'active'
                    && $user->id !== $this->message->actor_id
                    && ($setting->push_enabled ?? true)
                    && ! in_array($this->message->type->value, $setting->muted_types ?? [], true)
                    && $access->canSeeMessage($user, $this->message);
            })
            ->each(fn (FeedDevice $device) => rescue(fn () => $this->sendTo($device, $fcm)));
    }

    private function sendTo(FeedDevice $device, FcmClient $fcm): void
    {
        $delivered = $fcm->send(
            $device->token,
            $this->message->title,
            implode("\n", array_filter([
                $this->message->amount === null ? null : '৳ '.number_format($this->message->amount, 2),
                $this->message->tenant?->name,
            ])),
            ['group' => $this->message->groupKey(), 'message_id' => (string) $this->message->id]
        );

        if (! $delivered) {
            $device->delete();
        }
    }
}
