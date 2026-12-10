<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\IssueLoginToken;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function login(Request $request, IssueLoginToken $issueLoginToken): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => 'required',
        ]);

        $credentials = $request->only('email', 'password');

        if (Auth::attempt($credentials)) {
            $user = Auth::user();

            if ($user->status !== 'active') {
                Auth::logout();

                return errorResponse('Your account is inactive. Please contact the administrator.');
            }

            return $issueLoginToken($user);
        }

        return errorResponse('Invalid credentials');
    }
}
