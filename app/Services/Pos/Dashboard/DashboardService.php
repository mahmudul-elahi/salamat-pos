<?php

namespace App\Services\Pos\Dashboard;

use App\Helpers\Traits\DateRangeHelper;
use App\Models\Pos\Contact\Contact;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\PurchaseReturn\PurchaseReturn;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\Sale\SaleItem;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Models\Pos\Transaction\Transaction;
use App\Services\BaseService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService extends BaseService
{
    use DateRangeHelper;

    public function totalSaleAmount()
    {
        return Sale::query()
            ->sum('grand_total');
    }

    public function totalPurchasesAmount()
    {
        return Purchase::query()
            ->sum('grand_total');
    }

    public function totalSaleReturnAmount()
    {
        return SaleReturn::query()
            ->sum('grand_total');
    }

    public function totalPurchasesReturnAmount()
    {
        return PurchaseReturn::query()
            ->sum('grand_total');
    }

    public function totalCustomer(): int
    {
        return Contact::query()->whereHas('sales')->count();
    }

    public function totalSupplier(): int
    {
        return Contact::query()->whereHas('purchases')->count();
    }

    public function totalPurchasesInvoice(): int
    {
        return Purchase::query()->count();
    }

    public function totalPurchasesReturnInvoice(): int
    {
        return PurchaseReturn::query()->count();
    }

    public function totalSaleInvoice(): int
    {
        return Sale::query()->count();
    }

    public function totalReturnSaleInvoice(): int
    {
        return SaleReturn::query()->count();
    }

    public function manipulatePurchasesOverviewChart($rangeType): array|Collection
    {
        return $this->totalsByPeriod(Purchase::query(), 'grand_total', 'purchases', $rangeType);
    }

    public function manipulatePurchaseReturnOverviewChart($rangeType): array|Collection
    {
        return $this->totalsByPeriod(PurchaseReturn::query(), 'grand_total', 'purchases_return', $rangeType);
    }

    public function manipulateSaleOverviewChart($rangeType): array|Collection
    {
        return $this->totalsByPeriod(Sale::query(), 'grand_total', 'sales', $rangeType);
    }

    public function manipulateSaleReturnOverviewChart($rangeType): array|Collection
    {
        return $this->totalsByPeriod(SaleReturn::query(), 'grand_total', 'sale_return', $rangeType);
    }

    public function topSaleProduct(): \Illuminate\Database\Eloquent\Collection
    {
        $currentYear = Carbon::now()->year;

        return SaleItem::query()
            ->select('products.product_name', DB::raw('CAST(SUM(sale_items.quantity) AS UNSIGNED) as quantity'))
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->whereYear('sales.date', $currentYear)
            ->groupBy('products.product_name')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get();
    }

    public function topSaleCustomer(): \Illuminate\Database\Eloquent\Collection
    {
        $currentYearMonth = Carbon::now()->month;

        return Sale::query()
            ->select('customers.name', DB::raw('COUNT(sales.contact_id) as total_sale'))
            ->join('customers', 'sales.contact_id', '=', 'customers.id')
            ->whereMonth('sales.date', $currentYearMonth)
            ->whereYear('sales.date', date('Y'))
            ->groupBy('sales.contact_id', 'customers.name')
            ->orderByDesc('total_sale')
            ->limit(5)
            ->get();
    }

    public function receivedPayment($rangeType): array|Collection
    {
        return $this->totalsByPeriod(Transaction::query()->whereIn('model_type', [Sale::class, PurchaseReturn::class]), 'amount', 'received_payment', $rangeType);
    }

    public function sentPayment($rangeType): array|Collection
    {
        return $this->totalsByPeriod(Transaction::query()->whereIn('model_type', [Purchase::class, SaleReturn::class]), 'amount', 'sent_payment', $rangeType);
    }

    /**
     * The database adds up each day, so only one row per day is loaded instead of every invoice.
     */
    private function totalsByPeriod(Builder $query, string $amountColumn, string $key, $rangeType): array|Collection
    {
        $dateRange = $this->dateRange($rangeType);

        $totals = $query
            ->when($dateRange->range, fn (Builder $query) => $query->whereBetween('date', $dateRange->range))
            ->select('date')
            ->selectRaw("SUM({$amountColumn}) as total")
            ->groupBy('date')
            ->orderBy('date')
            ->toBase()
            ->get()
            ->groupBy(fn ($day) => Carbon::parse($day->date)->format($dateRange->context))
            ->map(fn (Collection $days) => $days->sum('total'));

        return $dateRange->range
            ? $this->fillPeriods($key, $totals, $dateRange)
            : $totals->map(fn ($total) => [$key => $total]);
    }

    private function fillPeriods($keys, $sumGroups, $dateRange): array
    {
        $period = CarbonPeriod::create(...$dateRange->range);

        $data = [];

        foreach ($period->toArray() as $date) {

            $format = $date->format($dateRange->context);

            $data[$format] = [
                $keys => $sumGroups[$format] ?? 0,
                'context' => $format,
                'date' => $date->format('Y-m-d'),
            ];
        }

        return $data;
    }
}
