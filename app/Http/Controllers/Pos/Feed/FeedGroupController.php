<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos\Feed;

use App\Enums\FeedGroupEnum;
use App\Enums\FeedTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\Feed\FeedMessageRequest;
use App\Http\Resources\Pos\Feed\FeedMessageResource;
use App\Models\Pos\Feed\FeedRead;
use App\Models\Pos\Feed\FeedSetting;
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

        $groups = collect(FeedGroupEnum::cases())
            ->filter(fn (FeedGroupEnum $group) => $this->access->canSeeGroup($user, $group))
            ->map(function (FeedGroupEnum $group) use ($user, $reads, $muted): array {
                $messages = $this->access->messages($user, $group);
                $last = $messages->clone()->with(['actor:id,name', 'actor.media', 'tenant:id,name'])->latest('id')->first();

                return [
                    'key' => $group->value,
                    'title' => $group->title(),
                    'last_message' => $last ? new FeedMessageResource($last) : null,
                    'unread' => DB::query()->fromSub(
                        $messages->clone()
                            ->where('id', '>', $reads[$group->value] ?? 0)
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
        $kind = $this->authorizeGroup($request->user(), $group);
        $perPage = $request->integer('per_page', 30);

        $messages = $this->access->messages($request->user(), $kind)
            ->with(['actor:id,name', 'actor.media', 'tenant:id,name'])
            ->when($request->filled('before'), fn ($query) => $query->where('id', '<', $request->integer('before')))
            ->when($request->filled('after'), fn ($query) => $query->where('id', '>', $request->integer('after')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('shop_id'), fn ($query) => $query->where('tenant_id', $request->integer('shop_id')))
            ->when($request->filled('actor_id'), fn ($query) => $query->where('actor_id', $request->integer('actor_id')))
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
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

    /** Where the shops stand right now: one of them, or all together */
    public function summary(Request $request, string $group, ShopBalanceService $balances): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->authorizeGroup($user, $group) === FeedGroupEnum::Shop, 404);
        abort_unless(in_array(FeedTypeEnum::ClosingBalance->value, $this->access->types($user), true), 403);

        $request->validate(['shop_id' => ['nullable', 'integer']]);
        $shops = $this->access->shops($user)
            ->when($request->filled('shop_id'), fn ($shops) => $shops->where('id', $request->integer('shop_id')));
        abort_if($shops->isEmpty(), 403);

        return successResponse(
            'Summary fetched successfully',
            $balances->combinedSummary($shops, now(config('feed.timezone')))
        );
    }

    /** The people this person sees in the history group, most recently active first */
    public function employees(Request $request): JsonResponse
    {
        $lastActivity = $this->access->messages($request->user(), FeedGroupEnum::History)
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

    private function authorizeGroup(User $user, string $key): FeedGroupEnum
    {
        $group = FeedGroupEnum::tryFrom($key) ?? abort(404);
        abort_unless($this->access->canSeeGroup($user, $group), 403);

        return $group;
    }
}
