<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Http\Resources\Auth\AuthUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The response every successful login returns (password or passkey):
 * a new Sanctum token plus the user with their tenant.
 */
class IssueLoginToken
{
    public function __invoke(User $user): JsonResponse
    {
        $user->loadMissing('tenant');

        $token = $user->createToken("{$user->email}-AuthToken")->plainTextToken;

        return successResponse('Login successfully', [
            'access_token' => $token,
            'user' => new AuthUserResource($user),
        ]);
    }
}
