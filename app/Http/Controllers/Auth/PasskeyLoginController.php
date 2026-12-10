<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\IssueLoginToken;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * "Sign in with passkey". The API has no session, so the challenge is kept in
 * the cache under a random key for a few minutes and can be used only once.
 */
class PasskeyLoginController extends Controller
{
    private const int CHALLENGE_TTL_SECONDS = 300;

    public function options(): JsonResponse
    {
        $options = app(Config::getActionClass(
            'generate_passkey_authentication_options',
            GeneratePasskeyAuthenticationOptionsAction::class,
        ))->execute();

        $key = (string) Str::uuid();
        Cache::put($this->cacheKey($key), $options, self::CHALLENGE_TTL_SECONDS);

        return successResponse('', [
            'key' => $key,
            'options' => json_decode($options, true),
        ]);
    }

    public function login(Request $request, IssueLoginToken $issueLoginToken): JsonResponse
    {
        $request->validate([
            'key' => ['required', 'uuid'],
            // The browser's response, as the JSON string it produced.
            'passkey' => ['required', 'string', 'max:20000'],
        ]);

        $options = Cache::pull($this->cacheKey($request->string('key')->toString()));

        if (! is_string($options)) {
            return errorResponse('The passkey request expired. Please try again.');
        }

        try {
            $passkey = app(Config::getActionClass('find_passkey', FindPasskeyToAuthenticateAction::class))
                ->execute($request->string('passkey')->toString(), $options);
        } catch (Throwable) {
            $passkey = null;
        }

        /** @var User|null $user */
        $user = $passkey?->authenticatable;

        if (! $user) {
            return errorResponse('This passkey is not recognised. Sign in with your password instead.');
        }

        if ($user->status !== 'active') {
            return errorResponse('Your account is inactive. Please contact the administrator.');
        }

        return $issueLoginToken($user);
    }

    private function cacheKey(string $key): string
    {
        return "passkey-login:{$key}";
    }
}
