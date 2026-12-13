<?php

namespace App\Http\Controllers\Pos\Chat;

use App\Http\Controllers\Controller;
use App\Services\Chat\ChatChannelRegistry;
use Illuminate\Http\JsonResponse;

class ChatChannelController extends Controller
{
    public function __invoke(ChatChannelRegistry $channels): JsonResponse
    {
        return response()->json($channels->summary());
    }
}
