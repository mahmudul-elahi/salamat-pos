<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\User;
use App\Services\Pos\Feed\FeedRecorder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Feeds the notification app. It works after the change is committed and never
 * lets an error through, so a problem here cannot stop a sale.
 */
class FeedObserver
{
    public function __construct(private readonly FeedRecorder $recorder) {}

    public function created(Model $record): void
    {
        $actor = $this->actor();

        $this->afterCommit(fn () => $this->recorder->announce($record, $actor?->id));
        $this->record($actor, 'created', $record);
    }

    public function updated(Model $record): void
    {
        // Still the same step: a sale is created and gets its status right after.
        if ($record->wasRecentlyCreated || ! ($actor = $this->actor())) {
            return;
        }

        $changes = rescue(fn () => $this->recorder->changesOf($record), []);

        if ($changes !== []) {
            $this->record($actor, 'updated', $record, $changes);
        }
    }

    public function deleted(Model $record): void
    {
        $this->record($this->actor(), 'deleted', $record);
    }

    public function restored(Model $record): void
    {
        $this->record($this->actor(), 'restored', $record);
    }

    /**
     * @param  array<int, array{field: string, from: string|null, to: string|null}>  $changes
     */
    private function record(?User $actor, string $action, Model $record, array $changes = []): void
    {
        if ($actor) {
            $this->afterCommit(fn () => $this->recorder->recordActivity($actor, $action, $record, $changes));
        }
    }

    private function afterCommit(Closure $work): void
    {
        // Repair commands and imports are not news.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        rescue(fn () => DB::afterCommit(fn () => rescue($work)));
    }

    private function actor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
