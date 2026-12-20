<?php

namespace Tests\Feature\Http\Controllers\Pos\Courier;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Pos\Courier\CourierOrder;
use App\Models\Pos\Sale\Sale;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CarryBeeControllerTest extends TestCase
{
    use BuildsCourierSchema;

    private const int SALE_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Authenticate::class,
            AuthorizeMiddleware::class,
            PermissionMiddleware::class,
            EnsureUserBelongsToTenant::class,
        ]);

        config([
            'services.carrybee.base_url' => 'https://carrybee.test',
            'services.carrybee.client_id' => 'client-id',
            'services.carrybee.client_secret' => 'client-secret',
            'services.carrybee.client_context' => 'client-context',
            'services.carrybee.store_id' => null,
        ]);

        Cache::flush();
        $this->buildCourierSchema();

        DB::table('sales')->insert(['id' => self::SALE_ID, 'full_invoice_number' => 'PS-000123']);
    }

    public function test_store_order_sends_the_sale_to_carrybee_and_records_the_consignment(): void
    {
        Http::fake([
            'carrybee.test/api/v2/orders' => Http::response([
                'error' => false,
                'message' => 'Order created successfully',
                // Trimmed from a real sandbox reply.
                'data' => ['order' => ['id' => 8764837, 'consignment_id' => 'F1220MFM2DW', 'delivery_fee' => '60', 'discount' => '0', 'weight' => 500]],
            ]),
        ]);

        $response = $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload());

        $response->assertOk();

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://carrybee.test/api/v2/orders'
                && $request->hasHeader('Client-ID', 'client-id')
                && $request->hasHeader('Client-Secret', 'client-secret')
                && $request->hasHeader('Client-Context', 'client-context')
                && $request['store_id'] === '42'
                && $request['merchant_order_id'] === 'PS-000123'
                && $request['city_id'] === 1
                && $request['zone_id'] === 5
                && $request['product_type'] === 1
                && $request['delivery_type'] === 1
                && $request['collectable_amount'] === 1500
                && $request['item_weight'] === 500
                && ! isset($request['area_id']);
        });

        $courierOrder = CourierOrder::query()->sole();

        $this->assertSame('carrybee', $courierOrder->provider);
        $this->assertSame('F1220MFM2DW', $courierOrder->consignment_id);
        $this->assertSame(self::SALE_ID, (int) $courierOrder->sale_id);
        $this->assertEquals(60, $courierOrder->delivery_fee);
    }

    public function test_store_order_returns_422_and_saves_nothing_when_carrybee_reports_an_error(): void
    {
        Http::fake([
            'carrybee.test/api/v2/orders' => Http::response([
                'error' => true,
                'message' => 'Validation error',
                'causes' => ['zone_id' => [['type' => 'required']]],
            ]),
        ]);

        $response = $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload());

        $response->assertStatus(422)->assertJsonFragment(['message' => 'Validation error: zone_id required']);
        $this->assertSame(0, CourierOrder::query()->count());
    }

    public function test_store_order_returns_422_without_calling_carrybee_when_no_store_is_chosen_or_configured(): void
    {
        Http::fake();

        $response = $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload(['store_id' => null]));

        $response->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_track_returns_the_live_status_and_updates_the_stored_order(): void
    {
        DB::table('courier_orders')->insert([
            'provider' => 'carrybee', 'sale_id' => self::SALE_ID, 'consignment_id' => 'F1220MFM2DW', 'status' => 'pending',
            'recipient_name' => 'A', 'recipient_phone' => '01700000000', 'recipient_address' => 'X',
        ]);

        Http::fake([
            'carrybee.test/api/v2/orders/F1220MFM2DW/details' => Http::response([
                'error' => false,
                'message' => 'Order details',
                'data' => ['transfer_status' => 'Pickup requested', 'consignment_id' => 'F1220MFM2DW', 'delivery_fee' => '60', 'updated_at' => '2026-12-20T12:38:33+06:00'],
            ]),
        ]);

        $this->getJson(route('carrybee_trackings.index', 'F1220MFM2DW'))
            ->assertOk()
            ->assertJsonPath('data.0.message', 'Pickup requested');

        $this->assertSame('Pickup requested', CourierOrder::query()->sole()->status);
    }

    public function test_stores_falls_back_to_the_configured_store_when_carrybee_cannot_list_them(): void
    {
        config(['services.carrybee.store_id' => '23522']);

        Http::fake([
            'carrybee.test/api/v2/stores' => Http::response(['error' => true, 'message' => 'response preparation error: hub not found in map'], 404),
        ]);

        $this->getJson(route('carrybee_stores.index'))
            ->assertOk()
            ->assertExactJson(['data' => [['id' => '23522', 'name' => 'Default store (23522)', 'address' => null]]]);
    }

    public function test_stores_returns_422_when_carrybee_cannot_list_them_and_no_store_is_configured(): void
    {
        Http::fake([
            'carrybee.test/api/v2/stores' => Http::response(['error' => true, 'message' => 'hub not found in map'], 404),
        ]);

        $this->getJson(route('carrybee_stores.index'))->assertStatus(422);
    }

    public function test_cities_are_returned_as_id_and_name_pairs(): void
    {
        Http::fake([
            'carrybee.test/api/v2/cities' => Http::response([
                'error' => false,
                'data' => ['cities' => [['id' => 1, 'name' => 'Dhaka', 'extra' => 'x']]],
            ]),
        ]);

        $this->getJson(route('carrybee_cities.index'))
            ->assertOk()
            ->assertExactJson(['data' => [['id' => 1, 'name' => 'Dhaka']]]);
    }

    public function test_index_lists_only_carrybee_orders(): void
    {
        DB::table('courier_orders')->insert([
            ['provider' => 'carrybee', 'sale_id' => self::SALE_ID, 'recipient_name' => 'A', 'recipient_phone' => '01700000000', 'recipient_address' => 'X', 'item_type' => 1, 'delivery_type' => 2],
            ['provider' => 'pathao', 'sale_id' => self::SALE_ID, 'recipient_name' => 'B', 'recipient_phone' => '01800000000', 'recipient_address' => 'Y', 'item_type' => 2, 'delivery_type' => 48],
        ]);

        $this->getJson(route('carrybee_orders.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.recipient_name', 'A')
            ->assertJsonPath('data.0.delivery_type', 'Express')
            ->assertJsonPath('data.0.item_type', 'Parcel');
    }

    public function test_store_order_rounds_the_cod_amount_to_whole_taka(): void
    {
        Http::fake(['carrybee.test/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'C1', 'cod_fee' => 15]]])]);

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload(['amount_to_collect' => 1499.6]))
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request['collectable_amount'] === 1500);
        $this->assertDatabaseHas('courier_orders', ['consignment_id' => 'C1', 'amount_to_collect' => 1500, 'cod_fee' => 15]);
    }

    public function test_store_order_rejects_values_outside_carrybee_limits_without_calling_it(): void
    {
        Http::fake();

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload([
            'recipient_address' => 'Short',
            'item_weight' => 30,
            'amount_to_collect' => 150000,
        ]))->assertStatus(422)->assertJsonValidationErrors(['recipient_address', 'item_weight', 'amount_to_collect']);

        Http::assertNothingSent();
    }

    public function test_store_order_refuses_to_send_a_sale_twice_while_the_first_parcel_is_active(): void
    {
        Http::fake();
        $this->makeOrder(['consignment_id' => 'C1', 'status' => 'Pickup Requested']);

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload())
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'This sale was already sent via CarryBee (consignment C1). Cancel that parcel first to send it again.']);

        Http::assertNothingSent();
    }

    public function test_store_order_may_resend_a_sale_whose_parcel_was_cancelled(): void
    {
        Http::fake(['carrybee.test/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'C2']]])]);
        $this->makeOrder(['consignment_id' => 'C1', 'status' => 'Cancelled', 'cancellation_reason' => 'Wrong address']);

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload())->assertOk();

        $this->assertSame(1, CourierOrder::query()->count());
        $this->assertDatabaseHas('courier_orders', ['consignment_id' => 'C2', 'cancellation_reason' => null]);
    }

    public function test_store_order_refuses_a_sale_already_sent_with_another_courier(): void
    {
        Http::fake();
        $this->makeOrder(['provider' => 'pathao', 'consignment_id' => 'DP123', 'status' => 'Pickup_Requested']);

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload())
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'This sale was already sent via Pathao (consignment DP123). Cancel that parcel first to send it again.']);

        Http::assertNothingSent();
    }

    public function test_store_order_may_send_a_sale_whose_other_courier_parcel_was_returned(): void
    {
        Http::fake(['carrybee.test/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'C2']]])]);
        $this->makeOrder(['provider' => 'steadfast', 'tracking_code' => 'SF1', 'status' => 'Returned']);

        $this->postJson(route('carrybee_order.create', self::SALE_ID), $this->orderPayload())->assertOk();

        $this->assertDatabaseHas('courier_orders', ['provider' => 'steadfast', 'tracking_code' => 'SF1']);
        $this->assertDatabaseHas('courier_orders', ['provider' => 'carrybee', 'consignment_id' => 'C2']);
    }

    public function test_cancel_sends_the_reason_and_marks_the_parcel_cancelled(): void
    {
        Http::fake(['carrybee.test/api/v2/orders/C1/cancel' => Http::response(['error' => false, 'message' => 'Cancellation confirmed', 'data' => null], 202)]);
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'Pickup Requested']);

        $this->postJson(route('carrybee_order.cancel', $order->id), ['cancellation_reason' => 'Customer cancelled'])
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request['cancellation_reason'] === 'Customer cancelled');
        $this->assertDatabaseHas('courier_orders', ['id' => $order->id, 'status' => 'Cancelled', 'cancellation_reason' => 'Customer cancelled']);
    }

    public function test_cancel_is_refused_once_the_parcel_is_picked_up(): void
    {
        Http::fake();
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'In Transit']);

        $this->postJson(route('carrybee_order.cancel', $order->id), ['cancellation_reason' => 'Customer cancelled'])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_cancel_ignores_other_providers_orders(): void
    {
        Http::fake();
        $order = $this->makeOrder(['provider' => 'pathao', 'consignment_id' => 'P1', 'status' => 'pending']);

        $this->postJson(route('carrybee_order.cancel', $order->id), ['cancellation_reason' => 'Customer cancelled'])
            ->assertNotFound();
    }

    public function test_reverse_pickup_creates_a_linked_return_parcel_from_a_delivered_order(): void
    {
        Http::fake(['carrybee.test/api/v2/orders/C1/reverse-pickup' => Http::response([
            'error' => false,
            'data' => ['consignment_id' => 'R1', 'store_id' => '42', 'merchant_order_id' => 'PS-000123-RP1', 'delivery_fee' => '50'],
        ], 201)]);
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'Delivered', 'merchant_order_id' => 'PS-000123']);

        $this->postJson(route('carrybee_reverse_pickup.create', $order->id), ['item_weight' => 0.75, 'special_instruction' => 'Box is damaged'])
            ->assertOk()
            ->assertJsonPath('result.consignment_id', 'R1');

        Http::assertSent(fn (Request $request) => $request['merchant_order_id'] === 'PS-000123-RP1'
            && $request['item_weight'] === 750
            && ! isset($request['customer_name']));

        $this->assertDatabaseHas('courier_orders', [
            'consignment_id' => 'R1',
            'order_kind' => 'reverse_pickup',
            'parent_id' => $order->id,
            'sale_id' => self::SALE_ID,
            'delivery_fee' => 50,
        ]);
    }

    public function test_reverse_pickup_is_refused_before_delivery(): void
    {
        Http::fake();
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'In Transit']);

        $this->postJson(route('carrybee_reverse_pickup.create', $order->id), [])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_exchange_creates_a_linked_exchange_parcel(): void
    {
        Http::fake(['carrybee.test/api/v2/orders/C1/exchange' => Http::response([
            'error' => false,
            'data' => ['order' => ['consignment_id' => 'EX1', 'delivery_fee' => '70', 'cod_fee' => 5]],
        ], 201)]);
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'Delivered']);

        $this->postJson(route('carrybee_exchange.create', $order->id), ['collectable_amount' => 200.4])
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request['collectable_amount'] === 200);
        $this->assertDatabaseHas('courier_orders', ['consignment_id' => 'EX1', 'order_kind' => 'exchange', 'is_exchange' => true, 'amount_to_collect' => 200]);

        // The sale's own parcel is still the original delivery.
        $this->assertSame('C1', Sale::query()->find(self::SALE_ID)->courierOrder->consignment_id);
    }

    public function test_address_details_returns_the_detected_city_and_zone(): void
    {
        Http::fake(['carrybee.test/api/v2/address-details' => Http::response(['error' => false, 'data' => ['city_id' => 14, 'zone_id' => 286, 'version' => 'v3']])]);

        $this->postJson(route('carrybee_address_details.index'), ['address' => 'House 5, Road 3, Banani'])
            ->assertOk()
            ->assertExactJson(['data' => ['city_id' => 14, 'zone_id' => 286]]);

        Http::assertSent(fn (Request $request) => $request['query'] === 'House 5, Road 3, Banani');
    }

    public function test_webhook_rejects_calls_without_the_shared_secret(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret']);

        $this->postJson(route('carrybee.webhook'), ['event' => 'order.delivered', 'consignment_id' => 'C1'])
            ->assertUnauthorized();

        $this->postJson(route('carrybee.webhook'), ['event' => 'order.delivered'], ['X-CB-Webhook-Integration-Header' => 'wrong'])
            ->assertUnauthorized();
    }

    public function test_webhook_fails_closed_when_no_secret_is_configured(): void
    {
        config(['services.carrybee.webhook_secret' => null]);

        $this->postJson(route('carrybee.webhook'), ['event' => 'order.delivered'], ['X-CB-Webhook-Integration-Header' => ''])
            ->assertUnauthorized();
    }

    public function test_webhook_integration_check_gets_202_and_the_secret_echoed_back(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret']);

        // What CarryBee really sends: only the event and a signature header.
        $this->postJson(route('carrybee.webhook'), ['event' => 'webhook.integration'], ['X-Carrybee-Webhook-Signature' => 'abc'])
            ->assertStatus(202)
            ->assertHeader('X-CB-Webhook-Integration-Header', 'cb-secret');
    }

    public function test_webhook_accepts_events_carrying_the_form_secret(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret', 'services.carrybee.webhook_signing_secret' => 'form-secret']);
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'pending']);
        $body = json_encode(['event' => 'order.picked', 'consignment_id' => 'C1']);
        $send = fn (string $signature) => $this->call('POST', route('carrybee.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CARRYBEE_WEBHOOK_SIGNATURE' => $signature,
        ], $body);

        $send('not-a-signature')->assertUnauthorized();
        $this->assertSame('pending', $order->fresh()->status);

        // What CarryBee actually sends: the form secret as-is.
        $send('form-secret')->assertStatus(202);
        $this->assertSame('Picked', $order->fresh()->status);

        $send(hash_hmac('sha256', $body, 'form-secret'))->assertStatus(202);
        $this->assertSame('Picked', $order->fresh()->status);

        $send(base64_encode(hash_hmac('sha256', $body, 'form-secret', true)))->assertStatus(202);
    }

    public function test_webhook_updates_status_and_amounts_from_events(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret']);
        $order = $this->makeOrder(['consignment_id' => 'C1', 'status' => 'pending']);
        $headers = ['X-CB-Webhook-Integration-Header' => 'cb-secret'];

        $this->postJson(route('carrybee.webhook'), [
            'event' => 'order.at-the-sorting-hub', 'consignment_id' => 'C1', 'timestamptz' => '2026-12-20T10:00:00+06:00',
        ], $headers)->assertStatus(202)->assertHeader('X-CB-Webhook-Integration-Header', 'cb-secret');

        $this->assertSame('At The Sorting Hub', $order->fresh()->status);

        $this->postJson(route('carrybee.webhook'), [
            'event' => 'order.delivered', 'consignment_id' => 'C1', 'collected_amount' => 1500, 'attempt' => 1,
        ], $headers)->assertStatus(202);

        $this->postJson(route('carrybee.webhook'), [
            'event' => 'order.paid', 'consignment_id' => 'C1', 'invoice_id' => 'IX1',
        ], $headers)->assertStatus(202);

        $order->refresh();
        $this->assertSame('Delivered', $order->status);
        $this->assertSame('Paid', $order->payment_status);
        $this->assertEquals(1500, $order->collected_amount);
        $this->assertCount(3, $order->raw_response['webhook_events']);
    }

    public function test_webhook_create_failed_is_matched_by_merchant_order_id(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret']);
        $order = $this->makeOrder(['consignment_id' => null, 'merchant_order_id' => 'PS-000123', 'status' => 'pending']);

        $this->postJson(route('carrybee.webhook'), [
            'event' => 'order.create-failed', 'merchant_order_id' => 'PS-000123', 'reason' => 'Invalid phone',
        ], ['X-CB-Webhook-Integration-Header' => 'cb-secret'])->assertStatus(202);

        $this->assertDatabaseHas('courier_orders', ['id' => $order->id, 'status' => 'Create Failed', 'cancellation_reason' => 'Invalid phone']);
    }

    public function test_webhook_for_an_unknown_parcel_is_acknowledged_and_ignored(): void
    {
        config(['services.carrybee.webhook_secret' => 'cb-secret']);

        $this->postJson(route('carrybee.webhook'), ['event' => 'order.picked', 'consignment_id' => 'NOPE'], ['X-CB-Webhook-Integration-Header' => 'cb-secret'])
            ->assertStatus(202);
    }

    private function makeOrder(array $attributes = []): CourierOrder
    {
        return CourierOrder::query()->create([
            'sale_id' => self::SALE_ID,
            'provider' => 'carrybee',
            'order_kind' => 'delivery',
            'store_id' => '42',
            'merchant_order_id' => 'PS-000123',
            'recipient_name' => 'Rahim',
            'recipient_phone' => '01711111111',
            'recipient_address' => 'House 1, Road 2, Gulshan',
            'item_type' => 1,
            'delivery_type' => 1,
            ...$attributes,
        ]);
    }

    private function orderPayload(array $overrides = []): array
    {
        return [
            'store_id' => '42',
            'store_name' => 'Main Store',
            'recipient_name' => 'Rahim',
            'recipient_phone' => '01711111111',
            'recipient_address' => 'House 1, Road 2, Gulshan',
            'recipient_city_id' => 1,
            'recipient_city_name' => 'Dhaka',
            'recipient_zone_id' => 5,
            'recipient_zone_name' => 'Gulshan',
            'item_type' => 1,
            'delivery_type' => 1,
            'item_quantity' => 1,
            'item_weight' => 0.5,
            'amount_to_collect' => 1500,
            ...$overrides,
        ];
    }
}
