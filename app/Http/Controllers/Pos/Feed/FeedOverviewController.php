<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos\Feed;

use App\Http\Controllers\Controller;
use App\Services\Pos\Feed\FeedAccess;
use App\Services\Pos\Feed\ShopOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedOverviewController extends Controller
{
    /** One day of all the shops this person works in, today when no day is given */
    public function __invoke(Request $request, FeedAccess $access, ShopOverviewService $overview): JsonResponse
    {
        $user = $request->user();
        $shops = $access->shops($user);
        $types = $access->types($user);
        abort_if($shops->isEmpty() || $overview->figures($types) === [], 403);

        $today = CarbonImmutable::now(config('feed.timezone'))->startOfDay();
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()]]);
        $day = $request->filled('date')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('date')->toString(), $today->timezone)
            : $today;

        return successResponse('Overview fetched successfully', $overview->overview($shops, $types, $day, $today));
    }
}
