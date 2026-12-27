<?php

declare(strict_types=1);

namespace App\Console\Commands\Feed;

use App\Enums\FeedTypeEnum;
use App\Models\Tenant\Tenant;
use App\Services\Pos\Feed\FeedPublisher;
use App\Services\Pos\Feed\ShopBalanceService;
use Illuminate\Console\Command;

class PostClosingBalancesCommand extends Command
{
    #[\Override]
    protected $signature = 'feed:post-closing-balances {slot : The time it is posted for, e.g. 08:00}';

    #[\Override]
    protected $description = 'Post the balance of every shop to its group in the notification app';

    public function handle(ShopBalanceService $balances, FeedPublisher $publisher): int
    {
        $slot = (string) $this->argument('slot');

        if (! in_array($slot, config('feed.closing_times'), true)) {
            $this->error("{$slot} is not one of the closing times in config/feed.php.");

            return self::FAILURE;
        }

        // At midnight the day that just ended is closed, not the one that starts.
        $isDayEnd = $slot === '00:00';
        $now = now(config('feed.timezone'));
        $day = $isDayEnd ? $now->subDay() : $now;

        $shops = Tenant::query()->where('is_ecommerce', false)->where('status', 'active')->get();
        $failed = 0;

        foreach ($shops as $shop) {
            try {
                $summary = $balances->daySummary($shop, $day);

                $publisher->publish(FeedTypeEnum::ClosingBalance, [
                    'tenant_id' => $shop->id,
                    'title' => $isDayEnd ? 'Closing balance' : 'Balance so far',
                    'amount' => $summary['balance'],
                    'data' => [...$summary, 'slot' => $slot, 'is_day_end' => $isDayEnd],
                    'dedupe_key' => "closing:{$shop->id}:{$summary['date']}:{$slot}",
                ]);
            } catch (\Throwable $exception) {
                // One shop's problem must not keep the others waiting.
                report($exception);
                $failed++;
            }
        }

        $this->info('Posted for '.($shops->count() - $failed)." of {$shops->count()} shops.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
