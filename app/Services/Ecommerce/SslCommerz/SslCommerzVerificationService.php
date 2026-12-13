<?php

declare(strict_types=1);

namespace App\Services\Ecommerce\SslCommerz;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Asks SSLCommerz itself (transaction query by tran_id, read-only) what
 * happened to an order's online payments, so staff can confirm a payment
 * without trusting our own records. Nothing on the order is changed; the
 * "Check Payment Status" action records a payment our system missed.
 *
 * Card numbers and bank transaction ids leave this class masked to their
 * last 4 characters.
 */
class SslCommerzVerificationService
{
    private const array PAID_STATUSES = ['VALID', 'VALIDATED'];

    /**
     * @return array{order: array<string, mixed>, payments: list<array<string, mixed>>, summary: array<string, mixed>}
     *
     * @throws GeneralException
     */
    public function verify(Order $order): array
    {
        $transactionIds = $this->transactionIdsFor($order);

        if ($transactionIds === []) {
            throw new GeneralException('No SSLCommerz payment was started for this order.', 404);
        }

        $payments = [];
        foreach ($transactionIds as $transactionId) {
            foreach ($this->transactions($transactionId) as $transaction) {
                $payments[] = $this->describe($transaction);
            }
        }

        $paid = round(array_sum(array_map(fn (array $payment) => $payment['completed'] ? $payment['amount'] : 0.0, $payments)), 2);
        $grandTotal = round((float) $order->grand_total, 2);
        $recordedPaid = round((float) $order->payable_amount, 2);

        return [
            'order' => [
                'invoice_number' => $order->invoice_number,
                'grand_total' => $grandTotal,
                'booking_amount' => round((float) $order->total_booking_amount, 2),
                'recorded_paid' => $recordedPaid,
                'recorded_due' => round((float) $order->due_amount, 2),
            ],
            'payments' => $payments,
            'summary' => [
                'paid_on_gateway' => $paid,
                'remaining' => max(0.0, round($grandTotal - $paid, 2)),
                'verdict' => match (true) {
                    $paid <= 0 => 'not_paid',
                    $paid + 0.009 < $grandTotal => 'partially_paid',
                    default => 'fully_paid',
                },
                // Paid on SSLCommerz but missing from our records (a lost IPN).
                'unrecorded' => $paid > $recordedPaid + 0.009,
            ],
        ];
    }

    /**
     * The order's own transaction id plus any recorded online payments.
     *
     * @return list<string>
     */
    private function transactionIdsFor(Order $order): array
    {
        $ids = OrderPaymentHistory::query()
            ->where('order_id', $order->id)
            ->where('payment_method', 'online')
            ->orderBy('id')
            ->pluck('transaction_id')
            ->toBase()
            ->push($order->transaction_id)
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        return array_slice($ids, 0, 5);
    }

    /**
     * Every attempt SSLCommerz has for one transaction id.
     *
     * @return list<array<string, mixed>>
     *
     * @throws GeneralException
     */
    private function transactions(string $transactionId): array
    {
        $config = $this->config();

        try {
            $response = Http::timeout(20)->acceptJson()->get($config['url'], [
                'store_id' => $config['store_id'],
                'store_passwd' => $config['store_password'],
                'tran_id' => $transactionId,
                'format' => 'json',
            ]);
        } catch (ConnectionException $e) {
            throw new GeneralException('Could not reach SSLCommerz. Please try again.', 502, $e);
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GeneralException('SSLCommerz sent an unreadable response (HTTP '.$response->status().').', 502);
        }

        if (($data['APIConnect'] ?? null) !== 'DONE') {
            throw new GeneralException('SSLCommerz refused the request: '.($data['APIConnect'] ?? 'unknown error'), 502);
        }

        return array_values(array_filter((array) ($data['element'] ?? []), is_array(...)));
    }

    /**
     * @param  array<string, mixed>  $t
     * @return array<string, mixed>
     */
    private function describe(array $t): array
    {
        $status = strtoupper((string) ($t['status'] ?? ''));
        $amount = round((float) ($t['amount'] ?? 0), 2);
        $storeAmount = isset($t['store_amount']) && $t['store_amount'] !== '' ? round((float) $t['store_amount'], 2) : null;

        return [
            'status' => $status !== '' ? $status : 'UNKNOWN',
            'completed' => in_array($status, self::PAID_STATUSES, true),
            // VALIDATED: the payment was confirmed through SSLCommerz's validation
            // API. That alone does not prove our records have it ("unrecorded").
            'validated' => $status === 'VALIDATED',
            'amount' => $amount,
            'store_amount' => $storeAmount,
            'fee' => $storeAmount !== null ? round($amount - $storeAmount, 2) : null,
            'bank_tran_id' => $this->lastFour($t['bank_tran_id'] ?? null),
            'card_no' => $this->lastFour($t['card_no'] ?? null),
            'card_type' => $this->text($t['card_type'] ?? null),
            'card_brand' => $this->text($t['card_brand'] ?? null),
            'card_issuer' => $this->text($t['card_issuer'] ?? null),
            'risk' => $this->text($t['risk_title'] ?? null),
            'risky' => isset($t['risk_level']) && (string) $t['risk_level'] !== '0',
            'error' => $this->text($t['error'] ?? null),
            'paid_at' => $this->time($t['tran_date'] ?? null),
            'validated_at' => $this->time($t['validated_on'] ?? null),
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

    /**
     * @return array{url: string, store_id: string, store_password: string}
     *
     * @throws GeneralException
     */
    private function config(): array
    {
        $storeId = (string) config('sslcommerz.apiCredentials.store_id');
        $password = (string) config('sslcommerz.apiCredentials.store_password');

        if ($storeId === '' || $password === '') {
            throw new GeneralException('SSLCommerz is not configured on this server.', 500);
        }

        return [
            'url' => config('sslcommerz.apiDomain').config('sslcommerz.apiUrl.transaction_status'),
            'store_id' => $storeId,
            'store_password' => $password,
        ];
    }
}
