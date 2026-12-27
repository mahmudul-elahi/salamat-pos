<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Http\Resources\Auth\AuthUserResource;
use App\Models\User;
use App\Services\Pos\Feed\FeedRecorder;
use Illuminate\Http\JsonResponse;

/**
 * The response every successful login returns (password or passkey):
 * a new Sanctum token plus the user with their tenant.
 */
class IssueLoginToken
{
    public function __construct(private readonly FeedRecorder $feedRecorder) {}

    public function __invoke(User $user): JsonResponse
    {
        $user->loadMissing('tenant');

        $token = $user->createToken("{$user->email}-AuthToken")->plainTextToken;

        // A problem with the history must not keep anyone out.
        rescue(fn () => $this->feedRecorder->recordLogin($user));

        return successResponse('Login successfully', [
            'access_token' => $token,
            'user' => new AuthUserResource($user),
        ]);
    }
}
