<?php

namespace Tests\Feature\Http\Controllers\Pos\Courier;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PathaoControllerTest extends TestCase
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
            'services.pathao.base_url' => 'https://pathao.test',
            'services.pathao.client_id' => 'client-id',
            'services.pathao.client_secret' => 'client-secret',
            'services.pathao.username' => 'username',
            'services.pathao.password' => 'password',
        ]);

        Cache::flush();
        $this->buildCourierSchema();

        DB::table('sales')->insert(['id' => self::SALE_ID, 'full_invoice_number' => 'PS-000123']);
    }

    /**
     * @return array<string, array{int|float|string, int}>
     */
    public static function amounts(): array
    {
        return [
            'whole taka' => [1500, 1500],
            'whole taka as text' => ['1500.00', 1500],
            'rounds up' => [1499.6, 1500],
            'rounds down' => ['1499.40', 1499],
            'already paid' => [0, 0],
        ];
    }

    #[DataProvider('amounts')]
    public function test_store_order_sends_and_saves_the_cod_amount_in_whole_taka(int|float|string $amount, int $expected): void
    {
        Http::fake([
            'pathao.test/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'token']),
            'pathao.test/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'P1', 'order_status' => 'Pending', 'delivery_fee' => 60]]),
        ]);

        $this->postJson(route('pathao_order.create', self::SALE_ID), $this->orderPayload(['amount_to_collect' => $amount]))
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pathao.test/aladdin/api/v1/orders'
            && $request['amount_to_collect'] === $expected);
        $this->assertDatabaseHas('courier_orders', ['consignment_id' => 'P1', 'provider' => 'pathao', 'amount_to_collect' => $expected]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        return [
            'store_id' => 42,
            'recipient_name' => 'Customer',
            'recipient_phone' => '01700000000',
            'recipient_address' => 'House 1, Road 2, Dhaka',
            'recipient_city_id' => 1,
            'recipient_city_name' => 'Dhaka',
            'recipient_zone_id' => 5,
            'recipient_zone_name' => 'Banani',
            'recipient_area_id' => null,
            'item_type' => 2,
            'delivery_type' => 48,
            'item_quantity' => 1,
            'item_weight' => 0.5,
            'amount_to_collect' => 1500,
            ...$overrides,
        ];
    }
}
