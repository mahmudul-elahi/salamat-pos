<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Http\Controllers\Auth\UserJoinController;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

// Each limit below has its own counter name (third parameter). Without one,
// every limit here shares a single counter per IP, so the group's 60/minute
// hits used up the 5/minute login limit after two or three attempts.
Route::group(['prefix' => 'auth', 'middleware' => ['guest', 'throttle:60,1']], function (Router $router) {

    $router->post('login', [LoginController::class, 'login'])->middleware('throttle:5,1,login')->name('login');
    $router->post('passkey/options', [PasskeyLoginController::class, 'options'])->middleware('throttle:20,1,passkey-options');
    $router->post('passkey/login', [PasskeyLoginController::class, 'login'])->middleware('throttle:10,1,passkey-login');
    $router->post('forgot-password', [ForgotPasswordController::class, 'forgotPassword'])->middleware(['check.email.config', 'throttle:5,1,forgot-password']);
    $router->post('confirm-password', [ConfirmPasswordController::class, 'confirmPassword'])->middleware('throttle:5,1,confirm-password');
    $router->post('user-join', [UserJoinController::class, 'join'])->middleware('throttle:5,1,user-join');
    $router->get('available-token/{token}', [UserJoinController::class, 'availableToken'])->middleware('throttle:20,1,available-token');

});
