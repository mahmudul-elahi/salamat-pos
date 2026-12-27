<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos\Feed;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\Feed\FeedSettingRequest;
use App\Models\Pos\Feed\FeedDevice;
use App\Models\Pos\Feed\FeedSetting;
use App\Models\User;
use App\Services\Pos\Feed\FcmClient;
use App\Services\Pos\Feed\FeedAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedSettingController extends Controller
{
    public function __construct(private readonly FeedAccess $access, private readonly FcmClient $fcm) {}

    /** Everything the app needs to know about the person who is logged in */
    public function index(Request $request): JsonResponse
    {
        return successResponse('Settings fetched successfully', $this->settingsOf($request->user()));
    }

    public function update(FeedSettingRequest $request): JsonResponse
    {
        FeedSetting::query()->updateOrCreate(['user_id' => $request->user()->id], $request->validated());

        return successResponse('Settings saved', $this->settingsOf($request->user()));
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $device = $request->validate([
            'token' => ['required', 'string', 'max:500'],
            'platform' => ['required', 'in:android,ios'],
        ]);

        // A phone that changes hands follows the person who logged in last.
        FeedDevice::query()->updateOrCreate(
            ['token_hash' => hash('sha256', $device['token'])],
            [...$device, 'user_id' => $request->user()->id]
        );

        return successResponse('Phone registered');
    }

    public function destroyDevice(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:500']])['token'];

        FeedDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('token_hash', hash('sha256', $token))
            ->delete();

        return successResponse('Phone removed');
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsOf(User $user): array
    {
        $setting = FeedSetting::query()->firstWhere('user_id', $user->id) ?? new FeedSetting;
        $reverb = config('broadcasting.connections.reverb');

        return [
            'user' => [
                ...$user->only(['id', 'name', 'email', 'phone']),
                'photo' => $user->profile_picture,
                'role' => $user->roles()->value('name'),
                'is_admin' => $this->access->isAdmin($user),
            ],
            'shops' => $this->access->shops($user)->map->only(['id', 'name'])->values(),
            'types' => $this->access->types($user),
            'muted_types' => $setting->muted_types ?? [],
            'push_enabled' => $setting->push_enabled,
            'push_available' => $this->fcm->isConfigured(),
            'closing_times' => config('feed.closing_times'),
            // Only what a client needs to connect. The secret stays here.
            'live' => [
                'key' => $reverb['key'],
                'host' => $reverb['options']['host'],
                'port' => (int) $reverb['options']['port'],
                'secure' => $reverb['options']['scheme'] === 'https',
            ],
        ];
    }
}
