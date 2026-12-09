<?php

declare(strict_types=1);

namespace App\Services\Ecommerce\Bkash;

use App\Enums\StatusEnum;
use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds the website's bKash payments by the payer's number (full or last 4
 * digits) or by a bKash TrxID. bKash's API cannot search by number, so a
 * number search covers the payments our records hold (every bKash payment
 * made on the website); a TrxID is also looked up live on bKash, which
 * finds payments the website does not know.
 *
 * Numbers and TrxIDs leave this class masked to their last 4 characters.
 */
class BkashPaymentSearchService
{
    private const int LIMIT = 50;

    public function __construct(private readonly BkashVerificationService $bkash) {}

    /**
     * @return array{query_type: string, results: list<array<string, mixed>>, bkash: array<string, mixed>|null}
     *
     * @throws GeneralException
     */
    public function search(string $query): array
    {
        $query = strtoupper(preg_replace('/[\s\-]+/', '', $query) ?? '');

        if (preg_match('/^(?=.*[A-Z])[A-Z0-9]{8,12}$/', $query)) {
            return [
                'query_type' => 'trx',
                'results' => $this->results(fn (Builder $q) => $q->where('transaction_id', $query)),
                'bkash' => $this->bkash->lookupTransaction($query),
            ];
        }

        $digits = ltrim($query, '+');
        if (preg_match('/^8801\d{9}$/', $digits)) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^01\d{9}$/', $digits)) {
            return [
                'query_type' => 'number',
                'results' => $this->results(fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('gateway_response->payerAccount', $digits)
                    ->orWhere('gateway_response->customerMsisdn', $digits)
                    ->orWhere('gateway_response->customerMsisdn', '88'.$digits))),
                'bkash' => null,
            ];
        }

        if (preg_match('/^\d{4}$/', $digits)) {
            return [
                'query_type' => 'last4',
                'results' => $this->results(fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('gateway_response->payerAccount', 'like', '%'.$digits)
                    ->orWhere('gateway_response->customerMsisdn', 'like', '%'.$digits))),
                'bkash' => null,
            ];
        }

        throw new GeneralException('Enter a full bKash number (01XXXXXXXXX), its last 4 digits, or a bKash TrxID.', 422);
    }

    /**
     * @param  callable(Builder): mixed  $match
     * @return list<array<string, mixed>>
     */
    private function results(callable $match): array
    {
        $query = OrderPaymentHistory::query()
            ->where('payment_method', 'bkash')
            ->with(['order' => fn ($q) => $q->withoutGlobalScopes()->with('customer:id,name')])
            ->orderByDesc('id')
            ->limit(self::LIMIT);

        $match($query);

        return $query->get()->map(function (OrderPaymentHistory $payment) {
            $res = $payment->gateway_response ?? [];
            $order = $payment->order;

            return [
                'order_id' => $order?->id,
                'invoice_number' => $order?->invoice_number,
                'customer_name' => $order?->customer?->name,
                'order_status' => $order ? (StatusEnum::tryFrom((int) $order->status)?->name ?? null) : null,
                'grand_total' => $order ? round((float) $order->grand_total, 2) : null,
                'payment_method' => $order?->payment_method,
                'amount' => round((float) ($res['amount'] ?? $payment->amount), 2),
                'status' => $res['transactionStatus'] ?? null,
                'trx_id' => $this->bkash->mask($res['trxID'] ?? $payment->transaction_id),
                'payer_account' => $this->bkash->mask($res['payerAccount'] ?? $res['customerMsisdn'] ?? null),
                'paid_at' => $this->bkash->formatBkashTime($res['paymentExecuteTime'] ?? null)
                    ?? $payment->created_at?->timezone('Asia/Dhaka')->format('j M Y, g:i:s A'),
            ];
        })->values()->all();
    }
}
