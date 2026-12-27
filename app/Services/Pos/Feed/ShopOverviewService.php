<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Enums\FeedTypeEnum;
use App\Models\Tenant\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One day of the shops in figures, for the first page of the app. A person only
 * gets the figures whose messages they may also see.
 */
class ShopOverviewService
{
    private const int DAYS = 7;

    /** Which figures come with which type of message */
    private const array FIGURES = [
        FeedTypeEnum::Sale->value => ['sales'],
        FeedTypeEnum::Purchase->value => ['purchases'],
        FeedTypeEnum::Deposit->value => ['deposits'],
        FeedTypeEnum::DepositStatus->value => ['deposits'],
        FeedTypeEnum::Withdraw->value => ['withdrawals'],
        FeedTypeEnum::ClosingBalance->value => ['balance', 'in', 'out', 'expenses'],
    ];

    public function __construct(private readonly ShopBalanceService $balances) {}

    /**
     * @param  Collection<int, Tenant>  $shops
     * @param  array<int, string>  $types
     * @return array<string, mixed>
     */
    public function overview(Collection $shops, array $types, CarbonImmutable $day, CarbonImmutable $today): array
    {
        $figures = $this->figures($types);
        $rows = $shops->values()->map(fn (Tenant $shop) => [
            'id' => $shop->id,
            'name' => $shop->name,
            ...array_intersect_key($this->dayOf($shop, $day), array_flip($figures)),
        ]);
        $seesSales = in_array('sales', $figures, true);

        return [
            'date' => $day->toDateString(),
            'today' => $today->toDateString(),
            'total' => collect($figures)->mapWithKeys(fn (string $figure) => [$figure => $this->sum($rows, $figure)])->all(),
            'shops' => $rows->all(),
            'days' => $seesSales ? $this->salesPerDay($shops, $today) : [],
            'month' => $seesSales ? $this->countAndTotal(
                $this->sales($shops, $day->startOfMonth(), $day->endOfMonth())
            ) : null,
        ];
    }

    /**
     * @param  array<int, string>  $types
     * @return array<int, string>
     */
    public function figures(array $types): array
    {
        return collect(self::FIGURES)->only($types)->flatten()->unique()->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function dayOf(Tenant $shop, CarbonImmutable $day): array
    {
        $summary = $this->balances->daySummary($shop, $day);

        return [
            ...$summary,
            'sales' => [
                ...$summary['sales'],
                'unpaid' => $this->sales(collect([$shop]), $day, $day)->where('status', '!=', 'paid')->count(),
            ],
            'expenses' => $this->countAndTotal(
                DB::table('expenses')->where('tenant_id', $shop->id)->whereDate('date', $day->toDateString()),
                'amount'
            ),
        ];
    }

    /**
     * Adds up a plain amount, or each part of a count with its total.
     *
     * @param  Collection<int, non-empty-array<string, mixed>>  $rows
     * @return float|array<string, float|int>
     */
    private function sum(Collection $rows, string $figure): float|array
    {
        $values = $rows->pluck($figure);

        if (! is_array($values->first())) {
            return round((float) $values->sum(), 2);
        }

        return collect(array_keys($values->first()))->mapWithKeys(fn (string $part) => [
            $part => $part === 'total' ? round((float) $values->sum($part), 2) : (int) $values->sum($part),
        ])->all();
    }

    /**
     * The last days up to today, also those without a sale.
     *
     * @param  Collection<int, Tenant>  $shops
     * @return array<int, array{date: string, total: float}>
     */
    private function salesPerDay(Collection $shops, CarbonImmutable $today): array
    {
        $first = $today->subDays(self::DAYS - 1);
        $totals = $this->sales($shops, $first, $today)
            ->selectRaw('DATE(date) as day, SUM(grand_total) as total')
            ->groupByRaw('DATE(date)')
            ->pluck('total', 'day');

        return collect(range(0, self::DAYS - 1))
            ->map(fn (int $offset) => $first->addDays($offset)->toDateString())
            ->map(fn (string $date) => ['date' => $date, 'total' => round((float) ($totals[$date] ?? 0), 2)])
            ->all();
    }

    /** @param  Collection<int, Tenant>  $shops */
    private function sales(Collection $shops, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('sales')
            ->whereNull('deleted_at')
            ->whereIn('tenant_id', $shops->pluck('id'))
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString());
    }

    /**
     * @return array{count: int, total: float}
     */
    private function countAndTotal(Builder $query, string $column = 'grand_total'): array
    {
        return ['count' => $query->clone()->count(), 'total' => round((float) $query->sum($column), 2)];
    }
}
