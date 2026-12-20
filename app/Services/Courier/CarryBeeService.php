<?php

namespace App\Services\Courier;

use App\Exceptions\GeneralException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CarryBee courier (Developers' API v2).
 *
 * Every request carries three static headers — Client-ID, Client-Secret and
 * Client-Context — so there is no token to issue or refresh. Responses are
 * wrapped as `{"error": bool, "message": "...", "data": {...}}`, and a 200 with
 * `error: true` is still a failure.
 */
class CarryBeeService
{
    private function client()
    {
        $config = config('services.carrybee');

        if (! $config['client_id'] || ! $config['client_secret'] || ! $config['client_context']) {
            throw new GeneralException('CarryBee credentials are not configured', 422);
        }

        return Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'Client-ID' => $config['client_id'],
                'Client-Secret' => $config['client_secret'],
                'Client-Context' => $config['client_context'],
            ]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.carrybee.base_url'), '/').'/api/v2/'.ltrim($path, '/');
    }

    /**
     * Returns the unwrapped `data` block.
     *
     * @throws GeneralException
     */
    private function request(string $method, string $path, array $payload = []): array
    {
        $response = $this->client()->{$method}($this->url($path), $payload);

        $body = $response->json() ?? [];

        if (! $response->successful() || ($body['error'] ?? false) === true) {
            // Some refusals (e.g. an exchange on an undelivered parcel) come back as
            // a bare HTTP 400 with an empty body.
            $message = $body['message'] ?? 'CarryBee refused the request (HTTP '.$response->status().')';

            // Validation errors come as {"causes": {"zone_id": [{"type": "required"}]}};
            // name the fields so the user can see what to fix.
            $causes = $body['causes'] ?? $body['errors'] ?? null;
            if (is_array($causes) && $causes !== []) {
                $message .= ': '.collect($causes)
                    ->map(fn ($problems, $field) => $field.' '.collect((array) $problems)->flatten()->filter(fn ($value) => is_string($value))->implode('/'))
                    ->implode(', ');
            }

            Log::error('CarryBee API error', [
                'path' => $path,
                'status' => $response->status(),
                'body' => $body,
            ]);

            throw new GeneralException($message, 422);
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * @throws GeneralException
     */
    public function getStores(): array
    {
        return $this->request('get', 'stores')['stores'] ?? [];
    }

    /**
     * City/zone/area lists barely change, so they are cached for a day rather
     * than fetched on every dropdown.
     *
     * @throws GeneralException
     */
    public function getCities(): array
    {
        return Cache::remember('carrybee_cities', now()->addDay(), fn () => $this->request('get', 'cities')['cities'] ?? []);
    }

    /**
     * @throws GeneralException
     */
    public function getZones(int $cityId): array
    {
        return Cache::remember(
            "carrybee_zones_{$cityId}",
            now()->addDay(),
            fn () => $this->request('get', "cities/{$cityId}/zones")['zones'] ?? []
        );
    }

    /**
     * @throws GeneralException
     */
    public function getAreas(int $cityId, int $zoneId): array
    {
        return Cache::remember(
            "carrybee_areas_{$cityId}_{$zoneId}",
            now()->addDay(),
            fn () => $this->request('get', "cities/{$cityId}/zones/{$zoneId}/areas")['areas'] ?? []
        );
    }

    /**
     * @throws GeneralException
     */
    public function createOrder(array $payload): array
    {
        return $this->request('post', 'orders', $payload);
    }

    /**
     * Current state of one order: `transfer_status` (e.g. "Pickup requested"),
     * amounts and `updated_at`. No event history is exposed.
     *
     * @throws GeneralException
     */
    public function getOrderDetails(string $consignmentId): array
    {
        return $this->request('get', 'orders/'.rawurlencode($consignmentId).'/details');
    }

    /**
     * @throws GeneralException
     */
    public function cancelOrder(string $consignmentId, string $reason): array
    {
        return $this->request('post', 'orders/'.rawurlencode($consignmentId).'/cancel', [
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Resolves a free-text address (min 10 characters) to `{city_id, zone_id}`.
     *
     * @throws GeneralException
     */
    public function addressDetails(string $address): array
    {
        return $this->request('post', 'address-details', ['query' => $address]);
    }

    /**
     * Return parcel from a delivered or partially delivered order. Omitted
     * fields default to the original order's values.
     *
     * @throws GeneralException
     */
    public function createReversePickup(string $consignmentId, array $payload): array
    {
        return $this->request('post', 'orders/'.rawurlencode($consignmentId).'/reverse-pickup', $payload);
    }

    /**
     * Exchange parcel from a delivered order; its consignment id starts "EX".
     *
     * @throws GeneralException
     */
    public function createExchange(string $consignmentId, array $payload): array
    {
        return $this->request('post', 'orders/'.rawurlencode($consignmentId).'/exchange', $payload);
    }

    /**
     * @throws GeneralException
     */
    public function createStore(array $payload): array
    {
        return $this->request('post', 'stores', $payload);
    }

    /**
     * The create-order reply nests the order under `data.order`; the fallbacks
     * keep this working if CarryBee flattens it. The full reply is stored on
     * the order either way.
     */
    public function consignmentIdFrom(array $data): ?string
    {
        $order = is_array($data['order'] ?? null) ? $data['order'] : $data;

        $id = $order['consignment_id'] ?? $order['tracking_id'] ?? $order['tracking_code'] ?? null;

        return $id !== null ? (string) $id : null;
    }
}
