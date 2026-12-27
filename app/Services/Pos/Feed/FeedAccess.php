<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Enums\FeedGroupEnum;
use App\Enums\FeedTypeEnum;
use App\Models\Pos\Feed\FeedMessage;
use App\Models\Tenant\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may see what in the notification app: people see their own shops and only
 * the kinds of record their POS role already lets them view. In the history group
 * people see themselves, or every employee if their role allows it.
 */
class FeedAccess
{
    public const string APP_PERMISSION = 'use_notification_app';

    /** @var array<int, bool> */
    private array $admins = [];

    /** @var array<int, Collection<int, string>> */
    private array $permissions = [];

    /** @var array<int, Collection<int, Tenant>> */
    private array $shops = [];

    /** @var array<int, array<int, string>> */
    private array $types = [];

    public function isAdmin(User $user): bool
    {
        return $this->admins[$user->id] ??= $user->isAppAdmin();
    }

    /** Administrators always may, others need the permission in their role */
    public function canUseApp(User $user): bool
    {
        return $user->getAttribute('status') === 'active'
            && ($this->isAdmin($user) || $this->permissions($user)->contains(self::APP_PERMISSION));
    }

    /**
     * The physical shops this person works in, or all of them for an administrator.
     *
     * @return Collection<int, Tenant>
     */
    public function shops(User $user): Collection
    {
        return $this->shops[$user->id] ??= ($this->isAdmin($user) ? Tenant::query() : $user->tenants())
            ->where('tenants.is_ecommerce', false)
            ->where('tenants.status', 'active')
            ->orderBy('tenants.id')
            ->get(['tenants.id', 'tenants.name']);
    }

    /**
     * @return array<int, string>
     */
    public function types(User $user): array
    {
        return $this->types[$user->id] ??= $this->resolveTypes($user);
    }

    public function canSeeGroup(User $user, FeedGroupEnum $group): bool
    {
        if ($group === FeedGroupEnum::History) {
            return true;
        }

        return $this->shops($user)->isNotEmpty() && $this->typesIn($user, $group) !== [];
    }

    public function canSeeEveryEmployee(User $user): bool
    {
        return in_array(FeedTypeEnum::Activity->value, $this->types($user), true);
    }

    public function canSeeMessage(User $user, FeedMessage $message): bool
    {
        if (! in_array($message->type->value, $this->types($user), true)) {
            return false;
        }

        return $this->isAdmin($user) || $this->shops($user)->contains('id', $message->tenant_id);
    }

    /**
     * The messages of one group that this person may see.
     *
     * @return Builder<FeedMessage>
     */
    public function messages(User $user, FeedGroupEnum $group): Builder
    {
        $messages = FeedMessage::query()->where('group', $group);

        if ($group === FeedGroupEnum::History) {
            return $messages->when(! $this->canSeeEveryEmployee($user), fn ($query) => $query->where('actor_id', $user->id));
        }

        return $messages
            ->whereIn('type', $this->typesIn($user, $group))
            ->when(
                $group === FeedGroupEnum::Shop || ! $this->isAdmin($user),
                fn ($query) => $query->whereIn('tenant_id', $this->shops($user)->pluck('id'))
            );
    }

    /**
     * @return array<int, string>
     */
    private function typesIn(User $user, FeedGroupEnum $group): array
    {
        return array_values(array_filter(
            $this->types($user),
            fn (string $type) => FeedTypeEnum::from($type)->group() === $group
        ));
    }

    /**
     * @return array<int, string>
     */
    private function resolveTypes(User $user): array
    {
        $types = collect(FeedTypeEnum::cases());

        if (! $this->isAdmin($user)) {
            $types = $types->filter(
                fn (FeedTypeEnum $type) => $this->permissions($user)->contains($type->permission())
            );
        }

        return $types->map(fn (FeedTypeEnum $type) => $type->value)->values()->all();
    }

    /**
     * @return Collection<int, string>
     */
    private function permissions(User $user): Collection
    {
        return $this->permissions[$user->id] ??= $user->roles()->with('permissions:id,name')->get()
            ->pluck('permissions')->flatten()->pluck('name');
    }
}
