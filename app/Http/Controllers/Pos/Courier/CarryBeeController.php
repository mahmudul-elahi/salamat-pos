<?php

namespace App\Http\Controllers\Pos\Courier;

use App\Exceptions\GeneralException;
use App\Filters\Pos\Courier\CourierOrderFilter;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Courier\Concerns\GuardsDuplicateParcels;
use App\Models\Pos\Courier\CourierOrder;
use App\Models\Pos\Sale\Sale;
use App\Services\Courier\CarryBeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CarryBeeController extends Controller
{
    use GuardsDuplicateParcels;

    private const string PROVIDER = 'carrybee';

    private const array DELIVERY_TYPES = [1 => 'Normal', 2 => 'Express'];

    private const array PRODUCT_TYPES = [1 => 'Parcel', 2 => 'Book', 3 => 'Document'];

    /** Statuses (lower-case) in which CarryBee still accepts a cancellation. */
    private const array CANCELLABLE_STATUSES = ['pending', 'pickup requested', 'assigned for pickup', 'pickup failed'];

    /** Statuses after which a return or exchange parcel can be raised. */
    private const array DELIVERED_STATUSES = ['delivered', 'partial delivery', 'partial delivered', 'partial_delivered', 'partially delivered'];

    /** Webhook events that carry no new status of their own. */
    private const array NON_STATUS_EVENTS = ['order.updated', 'order.paid'];

    public function __construct(protected CarryBeeService $carryBeeService, protected CourierOrderFilter $filter) {}

    public function index()
    {
        $perPage = request('per_page', 10);

        $baseQuery = CourierOrder::query()
            ->where('provider', self::PROVIDER)
            ->filters($this->filter);

        $grandTotal = (clone $baseQuery)->sum('amount_to_collect');

        $paginated = $baseQuery
            ->with(['sale:id,full_invoice_number', 'createdBy:id,name'])
            ->orderByRaw('COALESCE(courier_created_at, created_at) DESC')
            ->paginate($perPage)
            ->through(fn (CourierOrder $order) => [
                'id' => $order->id,
                'order_kind' => $order->order_kind,
                'invoice_number' => $order->sale?->full_invoice_number ?? '-',
                'sale_id' => $order->sale_id,
                'consignment_id' => $order->consignment_id,
                'store_name' => $order->store_name,
                'recipient_name' => $order->recipient_name,
                'recipient_phone' => $order->recipient_phone,
                'address' => collect([
                    $order->recipient_address,
                    $order->recipient_area_name,
                    $order->recipient_zone_name,
                    $order->recipient_city_name,
                ])->filter()->implode(', '),
                'item_type' => self::PRODUCT_TYPES[$order->item_type] ?? '-',
                'delivery_type' => self::DELIVERY_TYPES[$order->delivery_type] ?? '-',
                'amount_to_collect' => $order->amount_to_collect,
                'delivery_fee' => $order->delivery_fee,
                'cod_fee' => $order->cod_fee,
                'collected_amount' => $order->collected_amount,
                'payment_status' => $order->payment_status,
                'status' => $order->status,
                'cancellation_reason' => $order->cancellation_reason,
                'can_cancel' => $this->isCancellable($order),
                'can_return' => $this->isDelivered($order) && $order->order_kind === 'delivery',
                'created_by_name' => $order->createdBy?->name ?? '-',
                'created_at' => ($order->courier_created_at ?? $order->created_at)?->format('Y-m-d h:i A'),
            ]);

        return response()->json([
            ...$paginated->toArray(),
            'grand_total' => ['amount_to_collect' => round((float) $grandTotal, 2)],
        ]);
    }

    /**
     * CarryBee's store list can fail even when orders work (the sandbox answers
     * "hub not found in map"), so the configured CARRYBEE_STORE_ID is offered
     * as a fallback rather than leaving the picker empty.
     *
     * @throws GeneralException
     */
    public function stores()
    {
        $defaultStoreId = config('services.carrybee.store_id');

        try {
            $stores = collect($this->carryBeeService->getStores())
                ->map(fn ($store) => [
                    'id' => $store['id'] ?? $store['store_id'] ?? null,
                    'name' => $store['name'] ?? $store['store_name'] ?? null,
                    'address' => $store['address'] ?? null,
                ])
                ->filter(fn ($store) => $store['id'] !== null)
                ->values();
        } catch (GeneralException $exception) {
            if (! $defaultStoreId) {
                throw $exception;
            }

            Log::warning('CarryBee store list unavailable, offering the configured store: '.$exception->getMessage());
            $stores = collect();
        }

        if ($stores->isEmpty() && $defaultStoreId) {
            $stores->push(['id' => $defaultStoreId, 'name' => 'Default store ('.$defaultStoreId.')', 'address' => null]);
        }

        return response()->json(['data' => $stores]);
    }

    /**
     * @throws GeneralException
     */
    public function cities()
    {
        return response()->json(['data' => $this->idNameList($this->carryBeeService->getCities())]);
    }

    /**
     * @throws GeneralException
     */
    public function zones(int $cityId)
    {
        return response()->json(['data' => $this->idNameList($this->carryBeeService->getZones($cityId))]);
    }

    /**
     * @throws GeneralException
     */
    public function areas(int $cityId, int $zoneId)
    {
        return response()->json(['data' => $this->idNameList($this->carryBeeService->getAreas($cityId, $zoneId))]);
    }

    /**
     * Normalised to `{id, name}` so the address picker does not depend on
     * CarryBee's exact key names.
     */
    private function idNameList(array $items): array
    {
        return collect($items)
            ->map(fn ($item) => [
                'id' => $item['id'] ?? null,
                'name' => $item['name'] ?? null,
            ])
            ->filter(fn ($item) => $item['id'] !== null)
            ->values()
            ->all();
    }

    /**
     * Live status of one consignment, in the same `{data, track_url}` shape the
     * other couriers' track endpoints return. CarryBee reports only the current
     * status, so the stored order is updated to match.
     *
     * @throws GeneralException
     */
    public function track(string $consignmentId)
    {
        $details = $this->carryBeeService->getOrderDetails($consignmentId);

        $status = $details['transfer_status'] ?? null;

        if ($status) {
            CourierOrder::query()
                ->where('provider', self::PROVIDER)
                ->where('consignment_id', $consignmentId)
                ->update(array_filter([
                    'status' => $status,
                    'delivery_fee' => $details['delivery_fee'] ?? null,
                    'cod_fee' => $details['cod_fee'] ?? null,
                    'collected_amount' => $details['collected_amount'] ?? null,
                    'payment_status' => $details['payment_status'] ?? null,
                    'courier_updated_at' => now(),
                ], fn ($value) => ! is_null($value) && $value !== ''));
        }

        return response()->json([
            'data' => $status ? [['message' => $status, 'time' => $details['updated_at'] ?? null]] : [],
            'track_url' => null,
        ]);
    }

    /**
     * @throws GeneralException
     * @throws Throwable
     */
    public function storeOrder(Request $request, Sale $sale)
    {
        $data = $request->validate([
            'store_id' => ['nullable'],
            'store_name' => ['nullable', 'string', 'max:255'],
            // Limits mirror CarryBee's own, so mistakes surface on the form
            // instead of as a rejected parcel.
            'recipient_name' => ['required', 'string', 'min:2', 'max:99'],
            'recipient_phone' => ['required', 'string', 'max:20'],
            'recipient_alternative_phone' => ['nullable', 'string', 'max:20'],
            'recipient_address' => ['required', 'string', 'min:10', 'max:200'],
            'recipient_city_id' => ['required', 'integer'],
            'recipient_city_name' => ['required', 'string'],
            'recipient_zone_id' => ['required', 'integer'],
            'recipient_zone_name' => ['required', 'string'],
            'recipient_area_id' => ['nullable', 'integer'],
            'recipient_area_name' => ['nullable', 'string'],
            'item_type' => ['required', 'integer', 'in:'.implode(',', array_keys(self::PRODUCT_TYPES))],
            'delivery_type' => ['required', 'integer', 'in:'.implode(',', array_keys(self::DELIVERY_TYPES))],
            'item_quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'item_weight' => ['required', 'numeric', 'min:0.001', 'max:25'],
            'amount_to_collect' => ['required', 'numeric', 'min:0', 'max:100000'],
            'item_description' => ['nullable', 'string', 'max:254'],
            'special_instruction' => ['nullable', 'string', 'max:254'],
        ]);

        $this->ensureSaleNotAlreadySent($sale);

        // Falls back to the configured store so the common case needs no input.
        $storeId = $data['store_id'] ?? config('services.carrybee.store_id');

        if (! $storeId) {
            throw new GeneralException('No CarryBee store selected. Choose a store or set CARRYBEE_STORE_ID.', 422);
        }

        try {
            DB::beginTransaction();

            $response = $this->carryBeeService->createOrder(array_filter([
                'store_id' => (string) $storeId,
                'merchant_order_id' => $sale->full_invoice_number,
                'delivery_type' => (int) $data['delivery_type'],
                'product_type' => (int) $data['item_type'],
                'recipient_phone' => $data['recipient_phone'],
                // CarryBee's own spelling.
                'recipient_secendary_phone' => $data['recipient_alternative_phone'] ?? null,
                'recipient_name' => $data['recipient_name'],
                'recipient_address' => $data['recipient_address'],
                'city_id' => (int) $data['recipient_city_id'],
                'zone_id' => (int) $data['recipient_zone_id'],
                'area_id' => isset($data['recipient_area_id']) ? (int) $data['recipient_area_id'] : null,
                'special_instruction' => $data['special_instruction'] ?? null,
                'product_description' => $data['item_description'] ?? null,
                // The form takes kilograms; CarryBee wants whole grams (min 1).
                'item_weight' => max(1, (int) round($data['item_weight'] * 1000)),
                'item_quantity' => (int) $data['item_quantity'],
                // CarryBee takes whole Taka only.
                'collectable_amount' => (int) round((float) $data['amount_to_collect']),
            ], fn ($value) => ! is_null($value)));

            // The parcel already exists at CarryBee at this point, so a missing
            // id is logged rather than thrown: rolling back would drop our
            // record and invite a duplicate parcel on retry.
            $consignmentId = $this->carryBeeService->consignmentIdFrom($response);

            if (! $consignmentId) {
                Log::warning('CarryBee order created but no consignment id found in the response', [
                    'sale_id' => $sale->id,
                    'response' => $response,
                ]);
            }

            $order = is_array($response['order'] ?? null) ? $response['order'] : $response;

            $courierOrder = CourierOrder::query()->updateOrCreate(
                ['sale_id' => $sale->id, 'provider' => self::PROVIDER, 'order_kind' => 'delivery'],
                [
                    'created_by' => auth()->id(),
                    'provider' => self::PROVIDER,
                    'store_id' => $storeId,
                    'store_name' => $data['store_name'] ?? null,
                    'consignment_id' => $consignmentId,
                    'merchant_order_id' => $sale->full_invoice_number,
                    'recipient_name' => $data['recipient_name'],
                    'recipient_phone' => $data['recipient_phone'],
                    'recipient_alternative_phone' => $data['recipient_alternative_phone'] ?? null,
                    'recipient_address' => $data['recipient_address'],
                    'recipient_city_id' => $data['recipient_city_id'],
                    'recipient_city_name' => $data['recipient_city_name'],
                    'recipient_zone_id' => $data['recipient_zone_id'],
                    'recipient_zone_name' => $data['recipient_zone_name'],
                    'recipient_area_id' => $data['recipient_area_id'] ?? null,
                    'recipient_area_name' => $data['recipient_area_name'] ?? null,
                    'item_type' => $data['item_type'],
                    'delivery_type' => $data['delivery_type'],
                    'item_quantity' => $data['item_quantity'],
                    'item_weight' => $data['item_weight'],
                    'amount_to_collect' => (int) round((float) $data['amount_to_collect']),
                    'item_description' => $data['item_description'] ?? null,
                    'special_instruction' => $data['special_instruction'] ?? null,
                    'cancellation_reason' => null,
                    'status' => $order['order_status'] ?? $order['status'] ?? 'pending',
                    'delivery_fee' => $order['delivery_fee'] ?? null,
                    'cod_fee' => $order['cod_fee'] ?? null,
                    'collected_amount' => null,
                    'payment_status' => null,
                    'discount' => $order['discount'] ?? 0,
                    'courier_created_at' => now(),
                    'raw_response' => $response,
                ]
            );

            DB::commit();

            return successResponse('CarryBee order created successfully', [
                'consignment_id' => $consignmentId,
                'courier_order' => $courierOrder->only(['id', 'sale_id', 'consignment_id', 'status']),
            ]);
        } catch (Throwable $exception) {
            DB::rollBack();
            Log::error('CarryBee order creation failed: '.$exception->getMessage());

            throw $exception;
        }
    }

    /**
     * @throws GeneralException
     */
    public function cancel(Request $request, CourierOrder $courierOrder)
    {
        $this->ensureCarryBee($courierOrder);

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:199'],
        ]);

        if (! $courierOrder->consignment_id) {
            throw new GeneralException('This parcel has no CarryBee consignment id to cancel.', 422);
        }

        if (! $this->isCancellable($courierOrder)) {
            throw new GeneralException("A parcel that is \"{$courierOrder->status}\" can no longer be cancelled.", 422);
        }

        $this->carryBeeService->cancelOrder($courierOrder->consignment_id, $data['cancellation_reason']);

        $courierOrder->update([
            'status' => 'Cancelled',
            'cancellation_reason' => $data['cancellation_reason'],
            'courier_updated_at' => now(),
        ]);

        return successResponse('CarryBee parcel cancelled', [
            'courier_order' => $courierOrder->only(['id', 'consignment_id', 'status']),
        ]);
    }

    /**
     * Return parcel (customer → store) raised from a delivered order. Blank
     * fields default to the original order's values on CarryBee's side.
     *
     * @throws GeneralException
     */
    public function reversePickup(Request $request, CourierOrder $courierOrder)
    {
        $this->ensureReturnable($courierOrder);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'min:2', 'max:99'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'customer_address' => ['nullable', 'string', 'min:10', 'max:200'],
            'item_weight' => ['nullable', 'numeric', 'min:0.001', 'max:25'],
            'item_quantity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'product_value' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'product_description' => ['nullable', 'string', 'max:254'],
            'special_instruction' => ['nullable', 'string', 'max:254'],
        ]);

        $merchantOrderId = $this->childMerchantOrderId($courierOrder, 'RP');

        $response = $this->carryBeeService->createReversePickup($courierOrder->consignment_id, array_filter([
            'merchant_order_id' => $merchantOrderId,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'customer_address' => $data['customer_address'] ?? null,
            'item_weight' => isset($data['item_weight']) ? $this->grams($data['item_weight']) : null,
            'item_quantity' => isset($data['item_quantity']) ? (int) $data['item_quantity'] : null,
            'product_value' => isset($data['product_value']) ? (int) round((float) $data['product_value']) : null,
            'product_description' => $data['product_description'] ?? null,
            'special_instruction' => $data['special_instruction'] ?? null,
        ], fn ($value) => ! is_null($value) && $value !== ''));

        $child = $this->storeChildOrder($courierOrder, 'reverse_pickup', $merchantOrderId, $response, [
            'recipient_name' => $data['customer_name'] ?? $courierOrder->recipient_name,
            'recipient_phone' => $data['customer_phone'] ?? $courierOrder->recipient_phone,
            'recipient_address' => $data['customer_address'] ?? $courierOrder->recipient_address,
            'item_weight' => $data['item_weight'] ?? $courierOrder->item_weight,
            'item_quantity' => $data['item_quantity'] ?? $courierOrder->item_quantity,
            'amount_to_collect' => 0,
            'item_description' => $data['product_description'] ?? null,
            'special_instruction' => $data['special_instruction'] ?? null,
        ]);

        return successResponse('CarryBee return pickup created', [
            'consignment_id' => $child->consignment_id,
            'courier_order' => $child->only(['id', 'consignment_id', 'status']),
        ]);
    }

    /**
     * Exchange parcel from a delivered order: CarryBee delivers the new item
     * and brings the old one back. Its consignment id starts with "EX".
     *
     * @throws GeneralException
     */
    public function exchange(Request $request, CourierOrder $courierOrder)
    {
        $this->ensureReturnable($courierOrder);

        $data = $request->validate([
            'collectable_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'item_weight' => ['nullable', 'numeric', 'min:0.001', 'max:25'],
            'item_quantity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'product_description' => ['nullable', 'string', 'max:254'],
            'special_instruction' => ['nullable', 'string', 'max:254'],
        ]);

        $merchantOrderId = $this->childMerchantOrderId($courierOrder, 'EX');

        $response = $this->carryBeeService->createExchange($courierOrder->consignment_id, array_filter([
            'merchant_order_id' => $merchantOrderId,
            'collectable_amount' => isset($data['collectable_amount']) ? (int) round((float) $data['collectable_amount']) : null,
            'item_weight' => isset($data['item_weight']) ? $this->grams($data['item_weight']) : null,
            'item_quantity' => isset($data['item_quantity']) ? (int) $data['item_quantity'] : null,
            'product_description' => $data['product_description'] ?? null,
            'special_instruction' => $data['special_instruction'] ?? null,
        ], fn ($value) => ! is_null($value) && $value !== ''));

        $child = $this->storeChildOrder($courierOrder, 'exchange', $merchantOrderId, $response, [
            'recipient_name' => $courierOrder->recipient_name,
            'recipient_phone' => $courierOrder->recipient_phone,
            'recipient_address' => $courierOrder->recipient_address,
            'item_weight' => $data['item_weight'] ?? $courierOrder->item_weight,
            'item_quantity' => $data['item_quantity'] ?? 1,
            'amount_to_collect' => isset($data['collectable_amount']) ? (int) round((float) $data['collectable_amount']) : 0,
            'item_description' => $data['product_description'] ?? null,
            'special_instruction' => $data['special_instruction'] ?? null,
            'is_exchange' => true,
        ]);

        return successResponse('CarryBee exchange order created', [
            'consignment_id' => $child->consignment_id,
            'courier_order' => $child->only(['id', 'consignment_id', 'status']),
        ]);
    }

    /**
     * Guesses CarryBee's city and zone from a typed address, so the
     * dropdowns can be filled in for the user.
     *
     * @throws GeneralException
     */
    public function addressDetails(Request $request)
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'min:10', 'max:200'],
        ]);

        $details = $this->carryBeeService->addressDetails($data['address']);

        return response()->json(['data' => [
            'city_id' => $details['city_id'] ?? null,
            'zone_id' => $details['zone_id'] ?? null,
        ]]);
    }

    /**
     * Status pushes from CarryBee.
     *
     * - The integration check ({"event":"webhook.integration"}) carries no
     *   secret; CarryBee only wants a 202 that sends back its fixed account
     *   value in X-CB-Webhook-Integration-Header (CARRYBEE_WEBHOOK_SECRET).
     * - Real events are signed in X-Carrybee-Webhook-Signature with the secret
     *   typed into CarryBee's Webhook Integration form
     *   (CARRYBEE_WEBHOOK_SIGNING_SECRET): HMAC-SHA256 of the raw body.
     */
    public function webhook(Request $request)
    {
        $integrationValue = (string) config('services.carrybee.webhook_secret');

        // Fails closed: not configured means nothing is accepted.
        if ($integrationValue === '') {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $reply = fn (string $message) => response()
            ->json(['message' => $message], 202)
            ->header('X-CB-Webhook-Integration-Header', $integrationValue);

        // Answering the check changes nothing, so it needs no verification.
        if ($request->input('event') === 'webhook.integration') {
            Log::info('CarryBee webhook integration check', [
                'signature' => $request->header('X-Carrybee-Webhook-Signature'),
                'body' => $request->getContent(),
            ]);

            return $reply('Webhook integrated');
        }

        if (! $this->webhookIsAuthentic($request, $integrationValue)) {
            Log::warning('CarryBee webhook rejected', [
                'headers' => array_keys($request->headers->all()),
                'signature' => $request->header('X-Carrybee-Webhook-Signature'),
                'event' => $request->input('event'),
            ]);

            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        $event = (string) ($payload['event'] ?? '');
        $consignmentId = $payload['consignment_id'] ?? null;
        $merchantOrderId = $payload['merchant_order_id'] ?? null;

        // The integration check (and any event we cannot place) just needs the 202.
        if (! $event || (! $consignmentId && ! $merchantOrderId)) {
            return $reply('Webhook received');
        }

        $courierOrder = CourierOrder::query()
            ->where('provider', self::PROVIDER)
            ->when($consignmentId, fn ($query) => $query->where('consignment_id', $consignmentId))
            ->when(! $consignmentId, fn ($query) => $query->where('merchant_order_id', $merchantOrderId))
            ->latest('id')
            ->first();

        if (! $courierOrder) {
            Log::info('CarryBee webhook: no matching order, ignored', ['event' => $event, 'consignment_id' => $consignmentId, 'merchant_order_id' => $merchantOrderId]);

            return $reply('Order not found, ignored');
        }

        $changes = array_filter([
            'delivery_fee' => $payload['delivery_fee'] ?? null,
            'cod_fee' => $payload['cod_fee'] ?? null,
            'collected_amount' => $payload['collected_amount'] ?? null,
        ], fn ($value) => ! is_null($value) && $value !== '');

        if (! in_array($event, self::NON_STATUS_EVENTS, true)) {
            $changes['status'] = $this->statusFromEvent($event);
        }

        if ($event === 'order.paid') {
            $changes['payment_status'] = 'Paid';
        }

        if ($event === 'order.create-failed') {
            $changes['cancellation_reason'] = mb_substr((string) ($payload['reason'] ?? ''), 0, 255) ?: null;
        }

        $events = $courierOrder->raw_response['webhook_events'] ?? [];
        $events[] = [
            'received_at' => now()->toDateTimeString(),
            'event' => $event,
            'status' => $changes['status'] ?? null,
            'timestamp' => $payload['timestamptz'] ?? null,
            'payload' => $payload,
        ];

        $courierOrder->update([
            ...$changes,
            'courier_updated_at' => now(),
            'raw_response' => [
                ...($courierOrder->raw_response ?? []),
                // Bounded so a long-lived parcel cannot grow the row forever.
                'webhook_events' => array_slice($events, -50),
            ],
        ]);

        return $reply('Webhook processed');
    }

    /**
     * "order.at-the-sorting-hub" → "At The Sorting Hub".
     */
    /**
     * Accepts the signature header (HMAC-SHA256 of the raw body with the form
     * secret, as hex or base64, optionally "sha256=" prefixed), or the
     * integration header if CarryBee sends it on events.
     */
    private function webhookIsAuthentic(Request $request, string $integrationValue): bool
    {
        $header = (string) $request->header('X-CB-Webhook-Integration-Header');
        if ($header !== '' && hash_equals($integrationValue, $header)) {
            return true;
        }

        $signingSecret = (string) config('services.carrybee.webhook_signing_secret');
        $signature = preg_replace('/^sha256=/i', '', trim((string) $request->header('X-Carrybee-Webhook-Signature')));
        if ($signingSecret === '' || $signature === '') {
            return false;
        }

        $raw = hash_hmac('sha256', $request->getContent(), $signingSecret, true);

        return hash_equals(bin2hex($raw), strtolower($signature))
            || hash_equals(base64_encode($raw), $signature);
    }

    private function statusFromEvent(string $event): string
    {
        $slug = str_starts_with($event, 'order.') ? substr($event, 6) : $event;

        return match ($slug) {
            'created' => 'Pending',
            default => ucwords(str_replace(['-', '_'], ' ', $slug)),
        };
    }

    private function isCancellable(CourierOrder $order): bool
    {
        return (bool) $order->consignment_id
            && in_array(mb_strtolower((string) $order->status), self::CANCELLABLE_STATUSES, true);
    }

    private function isDelivered(CourierOrder $order): bool
    {
        return (bool) $order->consignment_id
            && in_array(mb_strtolower((string) $order->status), self::DELIVERED_STATUSES, true);
    }

    /**
     * Route model binding resolves any provider's row; only CarryBee ones belong here.
     */
    private function ensureCarryBee(CourierOrder $order): void
    {
        abort_unless($order->provider === self::PROVIDER, 404);
    }

    /**
     * @throws GeneralException
     */
    private function ensureReturnable(CourierOrder $order): void
    {
        $this->ensureCarryBee($order);

        if ($order->order_kind !== 'delivery' || ! $this->isDelivered($order)) {
            throw new GeneralException('Returns and exchanges can only be raised from a delivered CarryBee parcel.', 422);
        }
    }

    /**
     * "PS-003659-RP2": unique per child so CarryBee and the webhook can tell them apart.
     */
    private function childMerchantOrderId(CourierOrder $parent, string $prefix): string
    {
        $count = CourierOrder::query()->where('parent_id', $parent->id)->count() + 1;

        return mb_substr(($parent->merchant_order_id ?: 'ORDER-'.$parent->id).'-'.$prefix.$count, 0, 49);
    }

    private function grams(float|int|string $kilograms): int
    {
        return max(1, (int) round((float) $kilograms * 1000));
    }

    private function storeChildOrder(CourierOrder $parent, string $kind, string $merchantOrderId, array $response, array $attributes): CourierOrder
    {
        $consignmentId = $this->carryBeeService->consignmentIdFrom($response);
        $order = is_array($response['order'] ?? null) ? $response['order'] : $response;

        if (! $consignmentId) {
            Log::warning("CarryBee {$kind} created but no consignment id found in the response", [
                'parent_id' => $parent->id,
                'response' => $response,
            ]);
        }

        return CourierOrder::query()->create([
            ...$attributes,
            'sale_id' => $parent->sale_id,
            'created_by' => auth()->id(),
            'provider' => self::PROVIDER,
            'order_kind' => $kind,
            'parent_id' => $parent->id,
            'store_id' => $parent->store_id,
            'store_name' => $parent->store_name,
            'consignment_id' => $consignmentId,
            'merchant_order_id' => $merchantOrderId,
            'recipient_alternative_phone' => $parent->recipient_alternative_phone,
            'recipient_city_id' => $parent->recipient_city_id,
            'recipient_city_name' => $parent->recipient_city_name,
            'recipient_zone_id' => $parent->recipient_zone_id,
            'recipient_zone_name' => $parent->recipient_zone_name,
            'recipient_area_id' => $parent->recipient_area_id,
            'recipient_area_name' => $parent->recipient_area_name,
            'item_type' => $parent->item_type,
            'delivery_type' => $parent->delivery_type,
            'status' => 'Pending',
            'delivery_fee' => $order['delivery_fee'] ?? null,
            'cod_fee' => $order['cod_fee'] ?? null,
            'courier_created_at' => now(),
            'raw_response' => $response,
        ]);
    }
}
