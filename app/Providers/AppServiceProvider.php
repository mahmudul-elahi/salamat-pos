<?php

namespace App\Providers;

use App\Jobs\Product\MakeProductsSearchable;
use App\Models\Ecommerce\Order\Order;
use App\Observers\FeedObserver;
use App\Observers\OrderObserver;
use App\Services\Pos\Feed\FeedRequestLog;
use App\Services\Setting\SettingService;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\Scout;
use Meilisearch\Client as Meilisearch;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FeedRequestLog::class);

        // Scout's own client waits for as long as Meilisearch takes, and the page with it.
        $this->app->singleton(Meilisearch::class, fn (): Meilisearch => new Meilisearch(
            (string) config('scout.meilisearch.host'),
            config('scout.meilisearch.key'),
            new HttpClient(['connect_timeout' => 1, 'timeout' => 5]),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Order::observe(OrderObserver::class);
        Scout::makeSearchableUsing(MakeProductsSearchable::class);

        $this->recordEmployeeActivity();

        Schema::defaultStringLength(191);

        try {
            $settings = resolve(SettingService::class)->getFormattedSettings();
            View::composer('*', function ($view) use ($settings) {
                $view->with('settings', $settings);
            });

            foreach ($settings as $key => $setting) {
                if ($key == 'company_name') {
                    config()->set('app.name', $setting);
                }
                config()->set('settings.application.'.$key, $setting);
            }
        } catch (\Exception) {
        }
    }

    /** Feeds the notification app and its history. Which records count is set in config/feed.php. */
    private function recordEmployeeActivity(): void
    {
        foreach (['created', 'updated', 'deleted', 'restored'] as $action) {
            Event::listen("eloquent.{$action}: *", function (string $event, array $payload) use ($action): void {
                if (isset(config('feed.audited')[$payload[0]::class])) {
                    resolve(FeedObserver::class)->{$action}($payload[0]);
                }
            });
        }

        DB::listen(fn (QueryExecuted $query) => rescue(fn () => resolve(FeedRequestLog::class)->queryExecuted($query)));
        Event::listen(fn (RequestHandled $event) => rescue(fn () => resolve(FeedRequestLog::class)->requestHandled($event)));
    }
}
