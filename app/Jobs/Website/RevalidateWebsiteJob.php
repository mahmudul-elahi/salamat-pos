<?php

declare(strict_types=1);

namespace App\Jobs\Website;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the website that something changed, so it drops its cached copy.
 *
 * Runs after the database commit, so the website never reads the old value back. When the
 * website cannot be reached the job tries again later: a lost call would leave customers
 * looking at an old price.
 */
class RevalidateWebsiteJob implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before each retry: about 20 minutes in all.
     *
     * @var list<int>
     */
    public const array RETRY_DELAYS = [10, 60, 300, 900];

    public int $tries = 5;

    /**
     * @param  array{type: string, slug?: string}  $payload
     */
    public function __construct(public readonly array $payload)
    {
        $this->onQueue('business-high-priority');
        $this->afterCommit();
    }

    public function handle(): void
    {
        try {
            $response = Http::timeout(15)->post(config('app.frontend_url').'/api/revalidate', [
                ...$this->payload,
                'secret' => config('app.revalidation_secret'),
            ]);
        } catch (ConnectionException $exception) {
            $this->retryLater($exception->getMessage());

            return;
        }

        if ($response->successful()) {
            return;
        }

        if ($this->isPageUnknownToWebsite($response)) {
            // Without a slug the website refreshes every page, which covers this one.
            self::dispatch(['type' => $this->payload['type']]);

            return;
        }

        // A wrong secret or an unknown type stays wrong, however often it is sent.
        if ($response->clientError() && ! in_array($response->status(), [408, 429], true)) {
            Log::error('Website revalidation refused', ['payload' => $this->payload, 'status' => $response->status()]);

            return;
        }

        $this->retryLater("HTTP {$response->status()}");
    }

    private function isPageUnknownToWebsite(Response $response): bool
    {
        return $response->status() === 400
            && $this->payload['type'] === 'page-seo'
            && isset($this->payload['slug']);
    }

    /**
     * Retry by releasing the job rather than throwing, so a website outage can never surface
     * as an error where the change was saved.
     */
    private function retryLater(string $reason): void
    {
        $context = ['payload' => $this->payload, 'attempt' => $this->attempts(), 'reason' => $reason];

        if ($this->attempts() >= $this->tries) {
            Log::error('Website revalidation gave up', $context);

            return;
        }

        Log::warning('Website revalidation failed, retrying', $context);

        $this->release(self::RETRY_DELAYS[min($this->attempts(), count(self::RETRY_DELAYS)) - 1]);
    }
}
