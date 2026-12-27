<?php

namespace App\Providers;

use App\Models\Ecommerce\Order\Order;
use App\Models\Pos\Product\Product;
use App\Observers\FeedObserver;
use App\Observers\OrderObserver;
use App\Observers\ProductObserver;
use App\Services\Pos\Feed\FeedRequestLog;
use App\Services\Setting\SettingService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FeedRequestLog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Order::observe(OrderObserver::class);
        Product::observe(ProductObserver::class);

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
