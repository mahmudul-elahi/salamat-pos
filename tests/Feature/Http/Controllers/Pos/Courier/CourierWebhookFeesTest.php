<?php

namespace Tests\Feature\Http\Controllers\Pos\Courier;

use App\Models\Pos\Courier\CourierOrder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourierWebhookFeesTest extends TestCase
{
    use BuildsCourierSchema;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pathao.webhook_secret' => 'pathao-secret',
            'services.pathao.webhook_integration_secret' => 'pathao-integration',
            'services.steadfast.webhook_bearer_token' => 'steadfast-token',
        ]);

        $this->buildCourierSchema();
        DB::table('sales')->insert(['id' => 1, 'full_invoice_number' => 'PS-000123']);
    }

    public function test_pathao_webhook_records_the_cod_fee_and_collected_amount(): void
    {
        $order = $this->makeOrder('pathao', ['consignment_id' => 'DP1']);

        $this->postJson(route('pathao.webhook'), [
            'event' => 'order.delivered',
            'consignment_id' => 'DP1',
            'order_status' => 'Delivered',
            'delivery_fee' => 60,
            'total_fee' => 93.69,
            'collected_amount' => 3369,
        ], ['X-Pathao-Signature' => 'pathao-secret'])->assertStatus(202);

        $order->refresh();
        $this->assertSame('Delivered', $order->status);
        $this->assertEquals(60, $order->delivery_fee);
        $this->assertEquals(33.69, $order->cod_fee);
        $this->assertEquals(3369, $order->collected_amount);
    }

    public function test_pathao_paid_event_marks_the_order_paid_and_keeps_its_status(): void
    {
        $order = $this->makeOrder('pathao', ['consignment_id' => 'DP1', 'status' => 'Delivered', 'collected_amount' => 3369]);

        $this->postJson(route('pathao.webhook'), [
            'event' => 'order.paid',
            'consignment_id' => 'DP1',
            'invoice_id' => 'INV-1',
        ], ['X-Pathao-Signature' => 'pathao-secret'])->assertStatus(202);

        $order->refresh();
        $this->assertSame('Delivered', $order->status);
        $this->assertSame('Paid', $order->payment_status);
        $this->assertEquals(3369, $order->collected_amount);
    }

    public function test_steadfast_webhook_records_the_charge_and_collected_amount_on_delivery(): void
    {
        $order = $this->makeOrder('steadfast', ['consignment_id' => 'SF1', 'amount_to_collect' => 1500]);

        $this->postJson(route('steadfast.webhook'), [
            'consignment_id' => 'SF1',
            'status' => 'partial_delivered',
            'cod_amount' => 1200,
            'delivery_charge' => 110,
        ], ['Authorization' => 'Bearer steadfast-token'])->assertStatus(202);

        $order->refresh();
        $this->assertSame('partial_delivered', $order->status);
        $this->assertEquals(110, $order->delivery_fee);
        $this->assertEquals(1200, $order->collected_amount);
    }

    public function test_steadfast_cod_amount_is_not_treated_as_collected_before_delivery(): void
    {
        $order = $this->makeOrder('steadfast', ['consignment_id' => 'SF1']);

        $this->postJson(route('steadfast.webhook'), [
            'consignment_id' => 'SF1',
            'status' => 'pending',
            'cod_amount' => 1500,
            'delivery_charge' => 60,
        ], ['Authorization' => 'Bearer steadfast-token'])->assertStatus(202);

        $order->refresh();
        $this->assertEquals(60, $order->delivery_fee);
        $this->assertNull($order->collected_amount);
    }

    private function makeOrder(string $provider, array $attributes = []): CourierOrder
    {
        return CourierOrder::query()->create([
            'sale_id' => 1,
            'provider' => $provider,
            'order_kind' => 'delivery',
            'merchant_order_id' => 'PS-000123',
            'recipient_name' => 'Rahim',
            'recipient_phone' => '01711111111',
            'recipient_address' => 'House 1, Road 2, Gulshan',
            'status' => 'Pending',
            ...$attributes,
        ]);
    }
}
