<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos\Feed;

use App\Enums\FeedGroupEnum;
use App\Enums\FeedTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\Feed\FeedMessageRequest;
use App\Http\Resources\Pos\Feed\FeedMessageResource;
use App\Models\Pos\Feed\FeedMessage;
use App\Models\Pos\Feed\FeedRead;
use App\Models\Pos\Feed\FeedSetting;
use App\Models\Tenant\Tenant;
use App\Models\User;
use App\Services\Pos\Feed\FeedAccess;
use App\Services\Pos\Feed\ShopBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedGroupController extends Controller
{
    private const int UNREAD_LIMIT = 100;

    public function __construct(private readonly FeedAccess $access) {}

    /** The groups this person is in, with the last message and how many are unread */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $reads = FeedRead::query()->where('user_id', $user->id)->pluck('last_read_id', 'group_key');
        $muted = FeedSetting::query()->firstWhere('user_id', $user->id)->muted_types ?? [];

        $groups = collect([
            ...$this->access->shops($user)->map(fn (Tenant $shop) => ['kind' => FeedGroupEnum::Shop, 'shop' => $shop])->all(),
            ['kind' => FeedGroupEnum::Notification, 'shop' => null],
            ['kind' => FeedGroupEnum::History, 'shop' => null],
        ])
            ->filter(fn (array $group) => $this->access->canSeeGroup($user, $group['kind'], $group['shop']?->id))
            ->map(function (array $group) use ($user, $reads, $muted): array {
                ['kind' => $kind, 'shop' => $shop] = $group;
                $shopId = $shop?->id;
                $key = $shopId ? "shop-{$shopId}" : $kind->value;
                $messages = $this->access->messages($user, $kind, $shopId);
                $last = $messages->clone()->with(['actor:id,name', 'tenant:id,name'])->latest('id')->first();

                return [
                    'key' => $key,
                    'kind' => $kind->value,
                    'title' => match ($kind) {
                        FeedGroupEnum::Shop => $shop?->name,
                        FeedGroupEnum::Notification => 'Notifications',
                        FeedGroupEnum::History => 'History',
                    },
                    'shop_id' => $shopId,
                    'last_message' => $last ? new FeedMessageResource($last) : null,
                    'unread' => DB::query()->fromSub(
                        $messages->clone()
                            ->where('id', '>', $reads[$key] ?? 0)
                            ->whereNotIn('type', $muted)
                            // What you did yourself is not news to you.
                            ->where(fn ($query) => $query->whereNull('actor_id')->orWhere('actor_id', '!=', $user->id))
                            ->select('id')
                            ->limit(self::UNREAD_LIMIT),
                        'unread'
                    )->count(),
                ];
            })
            ->values();

        return successResponse('Groups fetched successfully', $groups);
    }

    /** One page of messages, newest first */
    public function messages(FeedMessageRequest $request, string $group): JsonResponse
    {
        [$kind, $shopId] = $this->authorizeGroup($request->user(), $group);
        $perPage = $request->integer('per_page', 30);

        $messages = $this->access->messages($request->user(), $kind, $shopId)
            ->with(['actor:id,name', 'tenant:id,name'])
            ->when($request->filled('before'), fn ($query) => $query->where('id', '<', $request->integer('before')))
            ->when($request->filled('after'), fn ($query) => $query->where('id', '>', $request->integer('after')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('shop_id'), fn ($query) => $query->where('tenant_id', $request->integer('shop_id')))
            ->when($request->filled('actor_id'), fn ($query) => $query->where('actor_id', $request->integer('actor_id')))
            ->latest('id')
            ->limit($perPage + 1)
            ->get();

        return successResponse('Messages fetched successfully', [
            'messages' => FeedMessageResource::collection($messages->take($perPage)),
            'has_more' => $messages->count() > $perPage,
        ]);
    }

    public function read(Request $request, string $group): JsonResponse
    {
        $this->authorizeGroup($request->user(), $group);
        $lastReadId = $request->validate(['last_read_id' => ['required', 'integer', 'min:0']])['last_read_id'];

        $read = FeedRead::query()->createOrFirst(['user_id' => $request->user()->id, 'group_key' => $group]);

        // Another phone may already be further.
        if ($lastReadId > (int) $read->last_read_id) {
            $read->update(['last_read_id' => $lastReadId]);
        }

        return successResponse('Group marked as read');
    }

    /** Where a shop stands right now */
    public function summary(Request $request, string $group, ShopBalanceService $balances): JsonResponse
    {
        [$kind, $shopId] = $this->authorizeGroup($request->user(), $group);
        abort_unless($kind === FeedGroupEnum::Shop, 404);
        abort_unless(in_array(FeedTypeEnum::ClosingBalance->value, $this->access->types($request->user()), true), 403);

        $shop = $this->access->shops($request->user())->firstWhere('id', $shopId);

        return successResponse('Summary fetched successfully', $balances->daySummary($shop, now(config('feed.timezone'))));
    }

    /** The people in the history group, most recently active first */
    public function employees(Request $request): JsonResponse
    {
        abort_unless($this->access->canSeeGroup($request->user(), FeedGroupEnum::History), 403);

        $lastActivity = FeedMessage::query()
            ->where('group', FeedGroupEnum::History)
            ->whereNotNull('actor_id')
            ->groupBy('actor_id')
            ->selectRaw('actor_id, MAX(id) as last_id')
            ->pluck('last_id', 'actor_id');

        $employees = User::withTrashed()->whereIn('id', $lastActivity->keys())->get(['id', 'name'])
            ->sortByDesc(fn (User $user) => $lastActivity[$user->id])
            ->map->only(['id', 'name'])
            ->values();

        return successResponse('Employees fetched successfully', $employees);
    }

    /**
     * @return array{0: FeedGroupEnum, 1: int|null}
     */
    private function authorizeGroup(User $user, string $key): array
    {
        $shopId = preg_match('/^shop-(\d+)$/', $key, $matches) ? (int) $matches[1] : null;
        $kind = $shopId ? FeedGroupEnum::Shop : FeedGroupEnum::tryFrom($key);

        abort_if($kind === null || ($kind === FeedGroupEnum::Shop && $shopId === null), 404);
        abort_unless($this->access->canSeeGroup($user, $kind, $shopId), 403);

        return [$kind, $shopId];
    }
}
