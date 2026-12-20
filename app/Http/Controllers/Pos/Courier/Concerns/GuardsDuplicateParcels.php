<?php

namespace App\Http\Controllers\Pos\Courier\Concerns;

use App\Exceptions\GeneralException;
use App\Models\Pos\Courier\CourierOrder;
use App\Models\Pos\Sale\Sale;

/**
 * Stops a sale from being booked twice. Sending again would create a second
 * real parcel, with the same courier or another one, so it is refused until
 * the first parcel is cancelled or has come back.
 */
trait GuardsDuplicateParcels
{
    private const array PROVIDER_LABELS = [
        'pathao' => 'Pathao',
        'steadfast' => 'Steadfast',
        'redx' => 'REDX',
        'carrybee' => 'CarryBee',
    ];

    /**
     * @throws GeneralException
     */
    protected function ensureSaleNotAlreadySent(Sale $sale): void
    {
        $active = CourierOrder::query()
            ->where('sale_id', $sale->id)
            ->where('order_kind', 'delivery')
            ->where(fn ($query) => $query->whereNotNull('consignment_id')->orWhereNotNull('tracking_code'))
            ->latest('id')
            ->get()
            ->first(fn (CourierOrder $order) => ! $order->allowsResend());

        if (! $active) {
            return;
        }

        $courier = self::PROVIDER_LABELS[$active->provider] ?? ucfirst((string) $active->provider);
        $reference = $active->consignment_id
            ? 'consignment '.$active->consignment_id
            : 'tracking '.$active->tracking_code;

        throw new GeneralException("This sale was already sent via {$courier} ({$reference}). Cancel that parcel first to send it again.", 422);
    }
}
