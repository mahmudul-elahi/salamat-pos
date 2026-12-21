<?php

declare(strict_types=1);

namespace App\Services\Ecommerce\Order;

use App\Enums\StatusEnum;
use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Models\Pos\Courier\CourierOrder;
use App\Models\Pos\Sale\Sale;
use App\Scopes\TenantScope;
use App\Services\Pos\Report\ProfitLoss\ProfitLossSummaryService;
use App\Services\Pos\Sale\SaleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReturnOrderToPendingService
{
    public function __construct(
        private readonly SaleService $saleService,
        private readonly ProfitLossSummaryService $profitLossSummaryService,
    ) {}

    /**
     * Puts a Confirmed, Rejected or Approved order back to Pending. Approving an order creates its sales and
     * takes the serials out of stock, so for an Approved order those are undone as well.
     *
     * @throws GeneralException
     */
    public function handle(Order $order): void
    {
        $deletedSaleIds = DB::transaction(function () use ($order): array {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            $deletedSaleIds = match ((int) $lockedOrder->status) {
                StatusEnum::Confirmed->value, StatusEnum::Rejected->value => [],
                StatusEnum::Approved->value => $this->undoSales($lockedOrder),
                default => throw new GeneralException('Only a confirmed, rejected or approved order can go back to pending.'),
            };

            $lockedOrder->status = StatusEnum::Pending->value;
            $lockedOrder->save();

            return $deletedSaleIds;
        });

        // Runs after the commit, and a report failure must not undo the status change.
        foreach ($deletedSaleIds as $saleId) {
            try {
                $this->profitLossSummaryService->recalculate($saleId);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * An order can have one sale per warehouse, so the tenant scope is lifted throughout.
     *
     * @return array<int, int> the ids of the deleted sales
     *
     * @throws GeneralException
     */
    private function undoSales(Order $order): array
    {
        $sales = Sale::withTrashed()
            ->withoutGlobalScope(TenantScope::class)
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->get();

        if ($sales->isEmpty()) {
            throw new GeneralException('This order is not linked to its sale because it was approved before going back to pending was supported, so it cannot go back automatically.');
        }

        // Sales already deleted from the sales list have had their stock restored there.
        $activeSales = $sales->reject(fn (Sale $sale) => $sale->trashed());

        $this->ensureSalesCanBeUndone($activeSales);

        foreach ($activeSales as $sale) {
            $this->saleService->setModel($sale)
                ->stockIncrementAndStatusUpdate(true)
                ->itemsDelete()
                ->saleDelete();
        }

        return $activeSales->pluck('id')->all();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     *
     * @throws GeneralException
     */
    private function ensureSalesCanBeUndone(Collection $sales): void
    {
        foreach ($sales as $sale) {
            $invoice = $sale->full_invoice_number;

            if ($sale->payments()->withoutGlobalScope(TenantScope::class)->exists()) {
                throw new GeneralException("Sale {$invoice} already has a payment. Remove the payment first.");
            }

            if ($sale->saleReturnItems()->exists()) {
                throw new GeneralException("Sale {$invoice} already has a return, so this order cannot go back to pending.");
            }

            $hasActiveParcel = CourierOrder::query()
                ->where('sale_id', $sale->id)
                ->get()
                ->contains(fn (CourierOrder $courierOrder) => ! $courierOrder->allowsResend());

            if ($hasActiveParcel) {
                throw new GeneralException("Sale {$invoice} is already booked with a courier. Cancel the parcel first.");
            }
        }
    }
}
