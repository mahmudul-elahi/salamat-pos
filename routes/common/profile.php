<?php

declare(strict_types=1);

use App\Http\Controllers\Profile\PasskeyController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Profile\ProfilePasswordController;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'admin', 'middleware' => ['auth:sanctum']], function (Router $router) {

    $router->get('profile', [ProfileController::class, 'index']);
    $router->post('profile', [ProfileController::class, 'update']);
    $router->post('logout', [ProfileController::class, 'logout']);
    $router->patch('change-password', [ProfilePasswordController::class, 'password']);
    $router->post('change-avatar', [ProfileController::class, 'avatar']);
    $router->get('profile/timezones', [ProfileController::class, 'timezones']);
    $router->patch('profile/timezone', [ProfileController::class, 'updateTimezone']);

    $router->get('passkeys', [PasskeyController::class, 'index']);
    $router->post('passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:10,1,passkey-register-options');
    $router->post('passkeys', [PasskeyController::class, 'store'])->middleware('throttle:10,1,passkey-register');
    $router->patch('passkeys/{passkey}', [PasskeyController::class, 'update'])->whereNumber('passkey');
    $router->delete('passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey');

});
