<?php

namespace App\Providers;

use App\Models\Ecommerce\Order\Order;
use App\Models\Pos\Product\Product;
use App\Observers\FeedObserver;
use App\Observers\OrderObserver;
use App\Observers\ProductObserver;
use App\Services\Setting\SettingService;
use Illuminate\Database\Eloquent\Model;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Order::observe(OrderObserver::class);
        Product::observe(ProductObserver::class);

        /** @var array<class-string<Model>, array<string, mixed>> $auditedModels */
        $auditedModels = config('feed.audited');
        foreach (array_keys($auditedModels) as $auditedModel) {
            $auditedModel::observe(FeedObserver::class);
        }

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
}
