<?php

declare(strict_types=1);

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * The signed-in user's own passkeys: list, add, rename, remove.
 */
class PasskeyController extends Controller
{
    private const int CHALLENGE_TTL_SECONDS = 300;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $passkeys = $user->passkeys()
            ->latest()
            ->get(['id', 'name', 'created_at', 'last_used_at']);

        return successResponse('', $passkeys);
    }

    /**
     * Step 1 of adding a passkey. Asks for the current password, so a stolen
     * login token alone can't add a passkey that keeps working after logout.
     *
     * @throws ValidationException
     */
    public function options(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The provided password was incorrect.',
            ]);
        }

        $options = app(Config::getActionClass(
            'generate_passkey_register_options',
            GeneratePasskeyRegisterOptionsAction::class,
        ))->execute($user);

        Cache::put($this->cacheKey($user), $options, self::CHALLENGE_TTL_SECONDS);

        return successResponse('', json_decode($options, true));
    }

    /**
     * Step 2: verify what the device created and save it.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // The browser's response, as the JSON string it produced.
            'passkey' => ['required', 'string', 'max:20000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $options = Cache::pull($this->cacheKey($user));

        if (! is_string($options)) {
            return errorResponse('The passkey request expired. Please try again.');
        }

        try {
            $passkey = app(Config::getActionClass('store_passkey', StorePasskeyAction::class))->execute(
                $user,
                $request->string('passkey')->toString(),
                $options,
                $request->getHost(),
                ['name' => $request->string('name')->trim()->toString()],
            );
        } catch (Throwable $exception) {
            Log::warning('Passkey registration failed', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
                'cause' => $exception->getPrevious()?->getMessage(),
            ]);

            return errorResponse('This passkey could not be saved. Please try again.');
        }

        return successResponse('Passkey added', $passkey->only(['id', 'name', 'created_at', 'last_used_at']));
    }

    public function update(Request $request, int $passkey): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $user->passkeys()->whereKey($passkey)->firstOrFail()
            ->update(['name' => $request->string('name')->trim()->toString()]);

        return successResponse('Passkey renamed');
    }

    public function destroy(Request $request, int $passkey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->passkeys()->whereKey($passkey)->firstOrFail()->delete();

        return successResponse('Passkey removed');
    }

    private function cacheKey(User $user): string
    {
        return "passkey-register:{$user->id}";
    }
}
