<?php

declare(strict_types=1);

namespace App\Services\Ecommerce\SslCommerz;

use App\Enums\OnlinePaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Finds the website's SSLCommerz (online) payments. SSLCommerz can only look a
 * payment up by our own transaction id, so the search runs on our records:
 *
 * - a phone number: every online order of that customer (account or delivery
 *   phone), whatever our records say about its payment, so staff can verify
 *   each live with SSLCommerz;
 * - 4 digits: recorded payments whose card or wallet number ends in them;
 * - an id: a bank transaction id, validation id, our transaction id, or the
 *   bKash/Nagad reference SSLCommerz shows as the card number.
 *
 * Card numbers and ids leave this class masked to their last 4 characters.
 */
class SslCommerzPaymentSearchService
{
    private const int LIMIT = 30;

    /**
     * @return array{query_type: string, results: list<array<string, mixed>>}
     *
     * @throws GeneralException
     */
    public function search(string $query): array
    {
        $query = preg_replace('/[\s\-]+/', '', $query) ?? '';
        $digits = ltrim($query, '+');

        if (preg_match('/^(?:88)?(01\d{9})$/', $digits, $m)) {
            return ['query_type' => 'phone', 'results' => $this->ordersForPhone(substr($m[1], 1))];
        }

        if (preg_match('/^\d{4}$/', $digits)) {
            return ['query_type' => 'last4', 'results' => $this->payments(fn (Builder $q) => $q
                ->where('gateway_response->card_no', 'like', '%'.$digits))];
        }

        if (preg_match('/^[A-Za-z0-9*]{6,40}$/', $query)) {
            $payments = $this->payments(fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('transaction_id', $query)
                ->orWhere('gateway_response->bank_tran_id', $query)
                ->orWhere('gateway_response->val_id', $query)
                ->orWhere('gateway_response->card_no', $query)));

            // An order that was never paid has no payment record, only its transaction id.
            $known = array_column($payments, 'order_id');
            $orders = $this->orders(fn (Builder $q) => $q->where('transaction_id', $query)->whereNotIn('id', $known ?: [0]));

            return ['query_type' => 'id', 'results' => array_values(array_merge($payments, $orders))];
        }

        throw new GeneralException('Enter a phone number (01XXXXXXXXX), the last 4 digits of a card or wallet, or a transaction id.', 422);
    }

    /**
     * Online orders whose customer or recipient phone is this number.
     *
     * @return list<array<string, mixed>>
     */
    private function ordersForPhone(string $tenDigits): array
    {
        return $this->orders(fn (Builder $q) => $q->where(fn (Builder $w) => $w
            ->where('recipient_phone', 'like', '%'.$tenDigits)
            ->orWhereHas('customer', fn (Builder $c) => $c->withoutGlobalScopes()->where(fn (Builder $p) => $p
                ->where('phone', 'like', '%'.$tenDigits)
                ->orWhere('secondary_phone', 'like', '%'.$tenDigits)))));
    }

    /**
     * @param  callable(Builder): mixed  $match
     * @return list<array<string, mixed>>
     */
    private function orders(callable $match): array
    {
        $query = Order::query()
            ->withoutGlobalScopes()
            ->where('payment_method', 'online')
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name')])
            ->orderByDesc('id')
            ->limit(self::LIMIT);

        $match($query);

        $orders = $query->get();
        $recorded = OrderPaymentHistory::query()
            ->whereIn('order_id', $orders->pluck('id'))
            ->where('payment_method', 'online')
            ->where('status', OnlinePaymentStatusEnum::Successful->value)
            ->orderByDesc('id')
            ->get()
            ->unique('order_id')
            ->keyBy('order_id');

        return $orders->map(fn (Order $order) => $this->row($order, $recorded->get($order->id)))->values()->all();
    }

    /**
     * Recorded successful SSLCommerz payments.
     *
     * @param  callable(Builder): mixed  $match
     * @return list<array<string, mixed>>
     */
    private function payments(callable $match): array
    {
        $query = OrderPaymentHistory::query()
            ->where('payment_method', 'online')
            ->where('status', OnlinePaymentStatusEnum::Successful->value)
            ->with(['order' => fn ($q) => $q->withoutGlobalScopes()->with(['customer' => fn ($c) => $c->withoutGlobalScopes()->select('id', 'name')])])
            ->orderByDesc('id')
            ->limit(self::LIMIT);

        $match($query);

        return $query->get()
            ->filter(fn (OrderPaymentHistory $payment) => $payment->order !== null)
            ->map(fn (OrderPaymentHistory $payment) => $this->row($payment->order, $payment))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(Order $order, ?OrderPaymentHistory $payment): array
    {
        $res = $payment?->gateway_response ?? [];

        return [
            'order_id' => $order->id,
            'invoice_number' => $order->invoice_number,
            // Our own id for the payment (not a card or bank number); the verify
            // modal needs it to record a payment our records missed.
            'transaction_id' => $order->transaction_id,
            'customer_name' => $order->customer?->name ?? $order->recipient_name,
            'order_status' => StatusEnum::tryFrom((int) $order->status)?->name,
            'payment_status' => OnlinePaymentStatusEnum::tryFrom((int) $order->payment_status)?->name,
            'grand_total' => round((float) $order->grand_total, 2),
            'recorded_paid' => round((float) $order->payable_amount, 2),
            'paid_amount' => $payment instanceof OrderPaymentHistory ? round((float) ($res['amount'] ?? $payment->amount), 2) : null,
            'method' => $this->text($res['card_type'] ?? null),
            'account' => $this->lastFour($res['card_no'] ?? null),
            'bank_tran_id' => $this->lastFour($res['bank_tran_id'] ?? null),
            'date' => $this->time($res['tran_date'] ?? null)
                ?? $order->created_at?->timezone('Asia/Dhaka')->format('j M Y, g:i:s A'),
        ];
    }

    private function lastFour(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : '••••'.substr($value, -4);
    }

    private function text(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    /** SSLCommerz times are Bangladesh time, e.g. "2026-12-09 13:27:22". */
    private function time(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $value, 'Asia/Dhaka')->format('j M Y, g:i:s A');
        } catch (Throwable) {
            return $value;
        }
    }
}
