<?php

namespace App\Services\Pos\Report\ProfitLoss;

use App\Models\Pos\ProfitLoss\ProfitLossSummary;
use App\Models\Pos\Sale\Sale;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProfitLossSummaryService
{
    public function recalculate(int $saleId): void
    {
        $sale = Sale::withTrashed()
            ->withoutGlobalScope(new TenantScope)
            ->find($saleId);

        if (! $sale || $sale->deleted_at) {
            $this->deleteSummaryBySaleId($saleId);

            return;
        }

        $rows = [...$this->buildRowsForSale($sale), ...$this->buildReturnRows($sale)];

        DB::transaction(function () use ($saleId, $rows) {
            $this->deleteSummaryBySaleId($saleId);
            $this->insertRows($rows);
        });
    }

    /**
     * Refreshes only the rows that deduct a sale's returns. A return belongs to the day the
     * item came back, so the rows of the original sale, often in an earlier month, stay as they are.
     */
    public function recalculateReturns(int $saleId): void
    {
        $sale = Sale::query()
            ->withoutGlobalScope(new TenantScope)
            ->find($saleId);

        if (! $sale) {
            return;
        }

        $rows = $this->buildReturnRows($sale);

        DB::transaction(function () use ($saleId, $rows) {
            $this->returnRowsQuery($saleId)->delete();
            $this->insertRows($rows);
        });
    }

    /**
     * Brings one period up to date. Sales dated in the period are rebuilt in full; a return in the
     * period of an older sale only gets its own rows, so earlier months do not change.
     *
     * @return array{before: array<string, float>, after: array<string, float>} the totals of the period
     */
    public function recalculatePeriod(string $from, string $to, bool $dryRun = false): array
    {
        $before = $this->periodTotals($from, $to);

        $sales = Sale::query()
            ->withoutGlobalScope(new TenantScope)
            ->whereBetween('date', [$from, $to])
            ->orderBy('id')
            ->get();

        $saleIds = $sales->pluck('id');

        $olderSales = Sale::query()
            ->withoutGlobalScope(new TenantScope)
            ->whereIn('id', $this->returnItemsQuery()->whereBetween('sale_returns.date', [$from, $to])->pluck('sale_return_items.sale_id'))
            ->whereNotBetween('date', [$from, $to])
            ->get();

        $rowsInPeriod = $sales
            ->flatMap(fn (Sale $sale) => [...$this->buildRowsForSale($sale), ...$this->buildReturnRows($sale)])
            ->concat($olderSales->flatMap(fn (Sale $sale) => $this->buildReturnRows($sale)))
            ->filter(fn (array $row) => substr((string) $row['sale_date'], 0, 10) >= $from && substr((string) $row['sale_date'], 0, 10) <= $to);

        $after = [
            'rows' => (float) $rowsInPeriod->count(),
            'sale' => round((float) $rowsInPeriod->sum('total_sale_price'), 2),
            'purchase' => round((float) $rowsInPeriod->sum('total_purchase_price'), 2),
            'profit' => round((float) $rowsInPeriod->sum('profit_loss'), 2),
        ];

        if ($dryRun) {
            return ['before' => $before, 'after' => $after];
        }

        // Rows whose sale was deleted or moved to another date since they were written.
        $strayIds = $this->periodQuery($from, $to)
            ->where('quantity', '>=', 0)
            ->whereNotIn('sale_id', $saleIds)
            ->distinct()
            ->pluck('sale_id');

        $saleIds->concat($strayIds)->each(fn (int $saleId) => $this->recalculate($saleId));

        $this->periodQuery($from, $to)
            ->where('quantity', '<', 0)
            ->pluck('sale_id')
            ->concat($olderSales->pluck('id'))
            ->unique()
            ->diff($saleIds)
            ->each(fn (int $saleId) => $this->recalculateReturns($saleId));

        return ['before' => $before, 'after' => $this->periodTotals($from, $to)];
    }

    public function rebuildAll(): void
    {
        $existingIds = ProfitLossSummary::query()
            ->withoutGlobalScope(new TenantScope)
            ->pluck('sale_id')
            ->toArray();

        Sale::query()
            ->withoutGlobalScope(new TenantScope)
            ->when(! empty($existingIds), fn ($q) => $q->whereNotIn('id', $existingIds))
            ->orderBy('id')
            ->chunk(500, fn ($sales) => $this->insertChunk($sales));
    }

    public function syncUpdated(): void
    {
        Sale::query()
            ->withoutGlobalScope(new TenantScope)
            ->where('updated_at', '>=', now()->subDay())
            ->orderBy('id')
            ->chunk(500, function ($sales) {
                foreach ($sales as $sale) {
                    $this->recalculate($sale->id);
                }
            });
    }

    private function insertChunk($sales): void
    {
        $this->insertRows(
            $sales
                ->flatMap(fn (Sale $sale) => [...$this->buildRowsForSale($sale), ...$this->buildReturnRows($sale)])
                ->all()
        );
    }

    private function buildRowsForSale($sale): array
    {
        $saleItems = DB::table('sale_items')
            ->where('sale_id', $sale->id)
            ->where('sale_type', '!=', 'exchange')
            ->whereNull('deleted_at')
            ->orderBy('id', 'asc')
            ->get();

        return $this->buildRows($sale, $saleItems);
    }

    /**
     * A return takes back both the sale price and the cost, as a row with negative amounts on the
     * date of the return. An item that is no longer on the sale was never counted, so its return
     * is not deducted either.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildReturnRows(Sale $sale): array
    {
        $returnItems = $this->returnItemsQuery()
            ->where('sale_return_items.sale_id', $sale->id)
            ->orderBy('sale_return_items.id')
            ->get(['sale_return_items.*', 'sale_returns.date', 'sale_returns.tenant_id', 'sale_returns.full_invoice_number']);

        if ($returnItems->isEmpty()) {
            return [];
        }

        $soldItems = DB::table('sale_items')
            ->where('sale_id', $sale->id)
            ->where('sale_type', '!=', 'exchange')
            ->whereNull('deleted_at')
            ->whereIn('serial_number', $returnItems->pluck('serial_number'))
            ->get()
            ->keyBy('serial_number');

        return $returnItems
            ->filter(fn ($item) => $soldItems->has($item->serial_number))
            ->map(function ($item) use ($sale, $soldItems) {
                $salePrice = $this->calculateDiscountedPrice($item);
                $purchaseUnitPrice = $this->purchaseUnitPrice($soldItems->get($item->serial_number));
                $purchasePrice = $purchaseUnitPrice * $item->quantity;

                return [
                    'sale_id' => $sale->id,
                    'tenant_id' => $item->tenant_id,
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'sale_date' => $item->date,
                    'full_invoice_number' => $item->full_invoice_number,
                    'quantity' => -$item->quantity,
                    'sale_unit_price' => (float) $item->unit_price,
                    'purchase_unit_price' => $purchaseUnitPrice,
                    'discount_type' => $item->discount_type,
                    'discount_amount' => $item->discount_amount,
                    'total_sale_price' => -$salePrice,
                    'total_purchase_price' => -$purchasePrice,
                    'profit_loss' => $purchasePrice - $salePrice,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The coupon lives on the sale, not on the items, so it has to be split
     * across the lines before each row can be written — otherwise every line
     * would carry the full coupon and the rows would no longer add up to the
     * sale's grand_total.
     */
    private function buildRows($sale, $items): array
    {
        $items = $items->values();

        $lineTotals = $items->map(fn ($item) => $this->calculateDiscountedPrice($item))->all();
        $couponShares = $this->allocateCoupon($lineTotals, (float) ($sale->coupon_amount ?? 0));

        return $items
            ->map(fn ($item, $index) => $this->prepareSummaryRow($sale, $item, $lineTotals[$index], $couponShares[$index]))
            ->toArray();
    }

    /**
     * Splits the coupon proportionally to each line's discounted total, so a
     * free (0 price) line absorbs none of it. Rounding remainder goes to the
     * last line so the shares always sum back to the full coupon.
     */
    private function allocateCoupon(array $lineTotals, float $coupon): array
    {
        $count = count($lineTotals);

        if ($count === 0) {
            return [];
        }
        if ($coupon <= 0) {
            return array_fill(0, $count, 0.0);
        }

        $sum = array_sum($lineTotals);
        $shares = [];
        $allocated = 0.0;

        foreach ($lineTotals as $index => $lineTotal) {
            if ($index === $count - 1) {
                $shares[$index] = round($coupon - $allocated, 2);

                continue;
            }

            $share = $sum > 0
                ? round($coupon * ($lineTotal / $sum), 2)
                : round($coupon / $count, 2);

            $shares[$index] = $share;
            $allocated += $share;
        }

        return $shares;
    }

    private function prepareSummaryRow($sale, $item, float $totalSalePrice, float $couponShare): array
    {
        $purchaseUnitPrice = $this->purchaseUnitPrice($item);
        $totalPurchasePrice = $purchaseUnitPrice * $item->quantity;
        $netSalePrice = $totalSalePrice - $couponShare;

        return [
            'sale_id' => $sale->id,
            'tenant_id' => $sale->tenant_id,
            'product_id' => $item->product_id,
            'product_variant_id' => $item->product_variant_id,
            'sale_date' => $sale->date,
            'full_invoice_number' => $sale->full_invoice_number,
            'quantity' => $item->quantity,
            'sale_unit_price' => (float) ($item->unit_price ?? 0),
            'purchase_unit_price' => $purchaseUnitPrice,
            'discount_type' => $item->discount_type,
            'discount_amount' => $item->discount_amount + $couponShare,
            'total_sale_price' => $netSalePrice,
            'total_purchase_price' => $totalPurchasePrice,
            'profit_loss' => ($netSalePrice - $totalPurchasePrice),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * First in, first out: a serial's second sale uses the cost of its second purchase.
     */
    private function purchaseUnitPrice(object $item): float
    {
        $occurrenceIndex = DB::table('sale_items')
            ->where('serial_number', $item->serial_number)
            ->where('id', '<', $item->id)
            ->whereNull('deleted_at')
            ->count();

        $purchasePriceData = DB::table('purchase_items')
            ->where('serial_number', $item->serial_number)
            ->whereNull('deleted_at')
            ->orderBy('id', 'asc')
            ->skip($occurrenceIndex)
            ->first()
            ??
            DB::table('purchase_items') // Fallback
                ->where('serial_number', $item->serial_number)
                ->orderBy('id', 'desc')
                ->first();

        return (float) ($purchasePriceData->unit_price ?? 0);
    }

    private function calculateDiscountedPrice($item): float
    {
        $unitPrice = (float) ($item->unit_price ?? $item->sale_unit_price ?? 0);
        $total = $unitPrice * $item->quantity;

        if ($item->discount_type === 'fixed') {
            return max(0, $total - (float) $item->discount_amount);
        }

        if ($item->discount_type === 'percent') {
            $discount = ($total * (float) $item->discount_amount) / 100;

            return max(0, $total - $discount);
        }

        return $total;
    }

    private function deleteSummaryBySaleId(int $saleId): void
    {
        ProfitLossSummary::query()
            ->withoutGlobalScope(new TenantScope)
            ->where('sale_id', $saleId)
            ->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertRows(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            ProfitLossSummary::query()->withoutGlobalScope(new TenantScope)->insert($chunk);
        }
    }

    /**
     * Return rows are the only rows with a negative quantity.
     *
     * @return EloquentBuilder<ProfitLossSummary>
     */
    private function returnRowsQuery(int $saleId): EloquentBuilder
    {
        return ProfitLossSummary::query()
            ->withoutGlobalScope(new TenantScope)
            ->where('sale_id', $saleId)
            ->where('quantity', '<', 0);
    }

    private function returnItemsQuery(): Builder
    {
        return DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->whereNull('sale_return_items.deleted_at')
            ->whereNull('sale_returns.deleted_at');
    }

    /**
     * @return EloquentBuilder<ProfitLossSummary>
     */
    private function periodQuery(string $from, string $to): EloquentBuilder
    {
        return ProfitLossSummary::query()
            ->withoutGlobalScope(new TenantScope)
            ->whereBetween('sale_date', [$from, $to]);
    }

    /**
     * @return array<string, float>
     */
    private function periodTotals(string $from, string $to): array
    {
        return [
            'rows' => (float) $this->periodQuery($from, $to)->count(),
            'sale' => round((float) $this->periodQuery($from, $to)->sum('total_sale_price'), 2),
            'purchase' => round((float) $this->periodQuery($from, $to)->sum('total_purchase_price'), 2),
            'profit' => round((float) $this->periodQuery($from, $to)->sum('profit_loss'), 2),
        ];
    }
}
