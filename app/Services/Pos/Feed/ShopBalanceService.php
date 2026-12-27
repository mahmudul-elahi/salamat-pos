<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Models\Tenant\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a shop holds, worked out from ledgers, expenses, withdrawals, deposits
 * and approved cash transfers. The Daily Closing page uses the same figures.
 */
class ShopBalanceService
{
    /** The balance at the start of the given day, over all shops when none is given */
    public function openingBalance(string $date, mixed $tenantId): float
    {
        $totals = $this->totals('<', $date, $tenantId);

        return $totals['in'] - $totals['out'];
    }

    /**
     * @return array{date: string, opening: float, in: float, out: float, balance: float, deposits: array{count: int, total: float}, withdrawals: array{count: int, total: float}, sales: array{count: int, total: float}, purchases: array{count: int, total: float}}
     */
    public function daySummary(Tenant $shop, CarbonInterface $day): array
    {
        $date = $day->toDateString();
        $opening = $this->openingBalance($date, $shop->id);
        $movement = $this->totals('=', $date, $shop->id);

        return [
            'date' => $date,
            'opening' => round($opening, 2),
            'in' => round($movement['in'], 2),
            'out' => round($movement['out'], 2),
            'balance' => round($opening + $movement['in'] - $movement['out'], 2),
            'deposits' => $this->countAndTotal('investments', 'amount', $date, $shop->id),
            'withdrawals' => $this->countAndTotal('incomes', 'amount', $date, $shop->id),
            'sales' => $this->countAndTotal('sales', 'grand_total', $date, $shop->id, softDeletes: true),
            'purchases' => $this->countAndTotal('purchases', 'grand_total', $date, $shop->id, softDeletes: true),
        ];
    }

    /**
     * The day of several shops added up, with the balance of each.
     *
     * @param  Collection<int, Tenant>  $shops
     * @return array{date: string, opening: float, in: float, out: float, balance: float, deposits: array{count: int, total: float}, shops: array<int, array{id: int, name: string, balance: float}>}
     */
    public function combinedSummary(Collection $shops, CarbonInterface $day): array
    {
        $days = $shops->values()->map(fn (Tenant $shop) => [
            'shop' => $shop,
            ...$this->daySummary($shop, $day),
        ]);

        return [
            'date' => $day->toDateString(),
            'opening' => round((float) $days->sum('opening'), 2),
            'in' => round((float) $days->sum('in'), 2),
            'out' => round((float) $days->sum('out'), 2),
            'balance' => round((float) $days->sum('balance'), 2),
            'deposits' => [
                'count' => (int) $days->sum('deposits.count'),
                'total' => round((float) $days->sum('deposits.total'), 2),
            ],
            'shops' => $days->map(fn (array $day) => [
                'id' => $day['shop']->id,
                'name' => $day['shop']->name,
                'balance' => $day['balance'],
            ])->all(),
        ];
    }

    /**
     * @return array{count: int, total: float}
     */
    private function countAndTotal(string $table, string $column, string $date, int $tenantId, bool $softDeletes = false): array
    {
        $row = DB::table($table)
            ->whereDate('date', $date)
            ->where('tenant_id', $tenantId)
            ->when($softDeletes, fn ($q) => $q->whereNull('deleted_at'))
            ->selectRaw("COUNT(*) as items, COALESCE(SUM({$column}), 0) as total")
            ->first();

        return ['count' => (int) $row->items, 'total' => round((float) $row->total, 2)];
    }

    /**
     * @return array{in: float, out: float}
     */
    private function totals(string $operator, string $date, mixed $warehouse): array
    {
        // Ledger: money received is stored as credit, money sent as debit
        $ledgers = DB::table('ledgers as l')
            ->whereDate('l.date', $operator, $date)
            ->when($warehouse, fn ($q) => $q->where('l.tenant_id', $warehouse))
            ->select(
                DB::raw('COALESCE(SUM(IFNULL(l.credit, 0)), 0) as debit'),
                DB::raw('COALESCE(SUM(IFNULL(l.debit, 0)), 0) as credit')
            );

        $expenses = DB::table('expenses')
            ->whereDate('date', $operator, $date)
            ->when($warehouse, fn ($q) => $q->where('tenant_id', $warehouse))
            ->select(DB::raw('0 as debit'), DB::raw('COALESCE(SUM(amount), 0) as credit'));

        $withdraws = DB::table('incomes')
            ->whereDate('date', $operator, $date)
            ->when($warehouse, fn ($q) => $q->where('tenant_id', $warehouse))
            ->select(DB::raw('0 as debit'), DB::raw('COALESCE(SUM(amount), 0) as credit'));

        $investments = DB::table('investments')
            ->whereDate('date', $operator, $date)
            ->when($warehouse, fn ($q) => $q->where('tenant_id', $warehouse))
            ->select(DB::raw('COALESCE(SUM(amount), 0) as debit'), DB::raw('0 as credit'));

        // Cash Transfer OUT — money leaves this warehouse (credit side)
        $cashTransferOut = DB::table('cash_transfers as ct')
            ->whereNull('ct.deleted_at')
            ->where('ct.status', 'approved')
            ->whereDate('ct.transfer_date', $operator, $date)
            ->when(
                $warehouse,
                fn ($q) => $q->where('ct.from_tenant_id', $warehouse),
                fn ($q) => $q->whereRaw('0=1')
            )
            ->select(
                DB::raw('0 as debit'),
                DB::raw('COALESCE(SUM(ct.amount), 0) as credit')
            );

        // Cash Transfer IN — money arrives at this warehouse (debit side)
        $cashTransferIn = DB::table('cash_transfers as ct')
            ->whereNull('ct.deleted_at')
            ->where('ct.status', 'approved')
            ->whereDate('ct.transfer_date', $operator, $date)
            ->when(
                $warehouse,
                fn ($q) => $q->where('ct.to_tenant_id', $warehouse),
                fn ($q) => $q->whereRaw('0=1')
            )
            ->select(
                DB::raw('COALESCE(SUM(ct.amount), 0) as debit'),
                DB::raw('0 as credit')
            );

        $merged = $ledgers
            ->unionAll($expenses)
            ->unionAll($withdraws)
            ->unionAll($investments)
            ->unionAll($cashTransferOut)
            ->unionAll($cashTransferIn);

        $totals = DB::query()
            ->fromSub($merged, 'ob')
            ->selectRaw('SUM(debit) as d, SUM(credit) as c')
            ->first();

        return ['in' => (float) ($totals->d ?? 0), 'out' => (float) ($totals->c ?? 0)];
    }
}
