<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Str;

/**
 * Makes sure nothing an employee saves is missing from the history. Bulk changes
 * and records without a line of their own fire no model event, so this looks at
 * what the request wrote to the database.
 */
class FeedRequestLog
{
    /** @var array{action: string, table: string}|null */
    private ?array $firstWrite = null;

    private bool $hasActivity = false;

    /** The history already tells about this request */
    public function activityRecorded(): void
    {
        $this->hasActivity = true;
    }

    public function queryExecuted(QueryExecuted $query): void
    {
        if ($this->firstWrite || $this->hasActivity) {
            return;
        }

        if (preg_match('/^\s*(insert(?: ignore)? into|update|delete from)\s+[`"]?(\w+)[`"]?(.{0,40})/is', $query->sql, $matches) !== 1) {
            return;
        }

        if (Str::is(config('feed.ignored_tables'), $matches[2])) {
            return;
        }

        $isSoftDelete = preg_match('/^\s*set\s+[`"\w.]*deleted_at/i', $matches[3]) === 1;

        $this->firstWrite = [
            'table' => $matches[2],
            'action' => match (true) {
                $isSoftDelete => ($query->bindings[0] ?? null) === null ? 'restored' : 'deleted',
                str_starts_with(strtolower($matches[1]), 'insert') => 'created',
                str_starts_with(strtolower($matches[1]), 'delete') => 'deleted',
                default => 'updated',
            },
        ];
    }

    public function requestHandled(RequestHandled $event): void
    {
        [$write, $hasActivity] = [$this->firstWrite, $this->hasActivity];
        [$this->firstWrite, $this->hasActivity] = [null, false];

        $user = auth()->user();

        if (! $write
            || $hasActivity
            || ! $user instanceof User
            || $event->request->isMethodSafe()
            || ! $event->request->is('api/admin/*')
            || $event->request->is(config('feed.ignored_requests'))
            || $event->response->getStatusCode() >= 400) {
            return;
        }

        resolve(FeedRecorder::class)->recordWrite($user, $write['action'], $write['table']);
        $this->hasActivity = false;
    }
}
