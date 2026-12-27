<?php

declare(strict_types=1);

use App\Http\Controllers\Pos\Feed\FeedGroupController;
use App\Http\Controllers\Pos\Feed\FeedOverviewController;
use App\Http\Controllers\Pos\Feed\FeedSettingController;
use App\Http\Middleware\EnsureCanUseNotificationApp;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

// The notification app. Who may use it at all is a permission of the role. What each person may see is decided by FeedAccess, from
// the shops they work in and the permissions of their role.
Route::group(['prefix' => 'feed', 'middleware' => EnsureCanUseNotificationApp::class], function (Router $router) {

    $router->get('overview', FeedOverviewController::class)->name('feed_overview');
    $router->get('groups', [FeedGroupController::class, 'index'])->name('feed_groups.index');
    $router->get('groups/{group}/messages', [FeedGroupController::class, 'messages'])->name('feed_groups.messages');
    $router->get('groups/{group}/summary', [FeedGroupController::class, 'summary'])->name('feed_groups.summary');
    $router->post('groups/{group}/read', [FeedGroupController::class, 'read'])->name('feed_groups.read');
    $router->get('employees', [FeedGroupController::class, 'employees'])->name('feed_employees.index');

    $router->get('settings', [FeedSettingController::class, 'index'])->name('feed_settings.index');
    $router->put('settings', [FeedSettingController::class, 'update'])->name('feed_settings.update');
    $router->post('devices', [FeedSettingController::class, 'storeDevice'])->name('feed_devices.store');
    $router->delete('devices', [FeedSettingController::class, 'destroyDevice'])->name('feed_devices.destroy');
});
