<?php

declare(strict_types=1);

namespace App\Services\Ecommerce\Bkash;

use App\Exceptions\GeneralException;
use App\Models\Ecommerce\Order\Order;
use App\Models\Ecommerce\Order\OrderPaymentHistory;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Asks bKash itself (tokenized checkout "payment status", read-only) what
 * happened to each bKash payment of a website order, so staff can confirm a
 * payment without trusting our own records. The website API (tekzo-api)
 * creates and executes the payments; this only reads them.
 *
 * Payer numbers and transaction ids leave this class masked to their last 4
 * characters.
 */
class BkashVerificationService
{
    private const string TOKEN_CACHE_KEY = 'bkash.verification.id_token';

    /** bKash id_tokens live 3600s; renew a little early. */
    private const int TOKEN_TTL_SECONDS = 3000;

    /**
     * @return array{order: array<string, mixed>, payments: list<array<string, mixed>>, summary: array<string, mixed>}
     *
     * @throws GeneralException
     */
    public function verify(Order $order): array
    {
        $paymentIds = $this->paymentIdsFor($order);

        if ($paymentIds === []) {
            throw new GeneralException('No bKash payment was started for this order.', 404);
        }

        $payments = array_map(fn (string $paymentId) => $this->describe($this->paymentStatus($paymentId), $order), $paymentIds);

        $paid = round(array_sum(array_map(
            fn (array $payment) => $payment['completed'] && $payment['invoice_matches'] ? $payment['amount'] : 0.0,
            $payments,
        )), 2);
        $grandTotal = round((float) $order->grand_total, 2);

        return [
            'order' => [
                'invoice_number' => $order->invoice_number,
                'grand_total' => $grandTotal,
                'recorded_paid' => round((float) $order->payable_amount, 2),
                'recorded_due' => round((float) $order->due_amount, 2),
            ],
            'payments' => $payments,
            'summary' => [
                'paid_on_bkash' => $paid,
                'remaining' => max(0.0, round($grandTotal - $paid, 2)),
                'verdict' => match (true) {
                    $paid <= 0 => 'not_paid',
                    $paid + 0.009 < $grandTotal => 'partially_paid',
                    default => 'fully_paid',
                },
            ],
        ];
    }

    /**
     * Looks one transaction up on bKash by its TrxID (read-only "search
     * transaction"), whether or not our records know it.
     *
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    public function lookupTransaction(string $trxId): array
    {
        $res = $this->post('/tokenized/checkout/general/searchTransaction', ['trxID' => $trxId], $this->token());

        if (isset($res['message']) && ! isset($res['statusCode'])) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $res = $this->post('/tokenized/checkout/general/searchTransaction', ['trxID' => $trxId], $this->token());
        }

        $found = ($res['statusCode'] ?? null) === '0000';
        $status = (string) ($res['transactionStatus'] ?? '');

        return [
            'found' => $found,
            'status' => $found ? ($status !== '' ? $status : 'Unknown') : null,
            'completed' => $found && $status === 'Completed',
            'status_message' => $res['statusMessage'] ?? $res['message'] ?? null,
            'amount' => $found ? round((float) ($res['amount'] ?? 0), 2) : null,
            'service_fee' => $found && isset($res['serviceFee']) ? round((float) $res['serviceFee'], 2) : null,
            'trx_id' => $this->lastFour($res['trxID'] ?? null),
            'payer_account' => $this->lastFour($res['customerMsisdn'] ?? $res['payerAccount'] ?? null),
            'transaction_type' => $res['transactionType'] ?? null,
            'paid_at' => $this->bkashTime($res['completedTime'] ?? $res['initiationTime'] ?? null),
        ];
    }

    /** "2026-12-08T21:51:21:140 GMT+0600" as shown to staff. */
    public function formatBkashTime(mixed $value): ?string
    {
        return $this->bkashTime($value);
    }

    public function mask(mixed $value): ?string
    {
        return $this->lastFour($value);
    }

    /**
     * Every bKash payment the order went through: the recorded successful ones
     * (a due can be paid later in a second payment), then the latest attempt.
     *
     * @return list<string>
     */
    private function paymentIdsFor(Order $order): array
    {
        $ids = OrderPaymentHistory::query()
            ->where('order_id', $order->id)
            ->where('payment_method', 'bkash')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(fn (OrderPaymentHistory $history) => $history->gateway_response['paymentID'] ?? null)
            ->push($order->paymentId)
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        return array_slice($ids, 0, 10);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    private function paymentStatus(string $paymentId): array
    {
        $response = $this->post('/tokenized/checkout/payment/status', ['paymentID' => $paymentId], $this->token());

        // An expired or revoked token: get a fresh one once.
        if (in_array($response['statusCode'] ?? null, ['2079', '9999'], true) || (isset($response['message']) && ! isset($response['statusCode']))) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->post('/tokenized/checkout/payment/status', ['paymentID' => $paymentId], $this->token());
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array<string, mixed>
     */
    private function describe(array $res, Order $order): array
    {
        $status = (string) ($res['transactionStatus'] ?? '');
        $invoice = (string) ($res['merchantInvoice'] ?? $res['merchantInvoiceNumber'] ?? '');

        return [
            'status' => $status !== '' ? $status : 'Unknown',
            'completed' => ($res['statusCode'] ?? null) === '0000' && $status === 'Completed',
            'status_code' => $res['statusCode'] ?? null,
            'status_message' => $res['statusMessage'] ?? null,
            'verification_status' => $res['verificationStatus'] ?? null,
            'amount' => round((float) ($res['amount'] ?? 0), 2),
            'service_fee' => isset($res['serviceFee']) ? round((float) $res['serviceFee'], 2) : null,
            'max_refundable' => isset($res['maxRefundableAmount']) ? round((float) $res['maxRefundableAmount'], 2) : null,
            'trx_id' => $this->lastFour($res['trxID'] ?? null),
            'payer_account' => $this->lastFour($res['payerAccount'] ?? $res['customerMsisdn'] ?? null),
            'merchant_invoice' => $invoice !== '' ? $invoice : null,
            'invoice_matches' => $invoice === $order->invoice_number,
            'started_at' => $this->bkashTime($res['paymentCreateTime'] ?? null),
            'paid_at' => $this->bkashTime($res['paymentExecuteTime'] ?? null),
        ];
    }

    private function lastFour(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : '••••'.substr($value, -4);
    }

    /** bKash sends e.g. "2026-12-08T21:51:21:140 GMT+0600". */
    private function bkashTime(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d\TH:i:s:v \G\M\TO', $value)
                ->setTimezone('Asia/Dhaka')
                ->format('j M Y, g:i:s A');
        } catch (Throwable) {
            return $value;
        }
    }

    /** @throws GeneralException */
    private function token(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function (): string {
            $config = $this->config();

            $response = $this->send('/tokenized/checkout/token/grant', [
                'app_key' => $config['app_key'],
                'app_secret' => $config['app_secret'],
            ], [
                'username' => $config['username'],
                'password' => $config['password'],
            ]);

            if (empty($response['id_token'])) {
                throw new GeneralException('bKash refused the merchant credentials: '.($response['statusMessage'] ?? $response['message'] ?? 'no token returned'), 502);
            }

            return (string) $response['id_token'];
        });
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    private function post(string $path, array $body, string $token): array
    {
        return $this->send($path, $body, [
            'Authorization' => $token,
            'X-APP-Key' => $this->config()['app_key'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws GeneralException
     */
    private function send(string $path, array $body, array $headers): array
    {
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders($headers)
                ->post($this->config()['base_url'].$path, $body);
        } catch (ConnectionException $e) {
            throw new GeneralException('Could not reach bKash. Please try again.', 502, $e);
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GeneralException('bKash sent an unreadable response (HTTP '.$response->status().').', 502);
        }

        return $data;
    }

    /**
     * @return array{base_url: string, username: string, password: string, app_key: string, app_secret: string}
     *
     * @throws GeneralException
     */
    private function config(): array
    {
        $config = (array) config('services.bkash');

        foreach (['base_url', 'username', 'password', 'app_key', 'app_secret'] as $key) {
            if (empty($config[$key])) {
                throw new GeneralException('bKash is not configured on this server.', 500);
            }
        }

        return $config;
    }
}
