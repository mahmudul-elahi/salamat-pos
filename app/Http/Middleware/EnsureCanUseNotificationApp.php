<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Pos\Feed\FeedAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps people out of the notification app unless their role may use it. It runs
 * on every request, so taking the permission away also ends open logins.
 */
class EnsureCanUseNotificationApp
{
    public function __construct(private readonly FeedAccess $access) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->access->canUseApp($request->user())) {
            return $next($request);
        }

        // The app logs out on this reason. Other refusals keep the login.
        return errorResponse(
            'Your account can’t use the Salamat app. Ask an administrator to allow it for your role.',
            ['reason' => 'app_access'],
            403
        );
    }
}
