<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Ecommerce\Order;

use App\Models\Ecommerce\Order\OrderList;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderListDiscountValueTest extends TestCase
{
    #[DataProvider('lines')]
    public function test_discount_in_taka(?string $type, string $amount, int $quantity, float $expected, float $percent = 0): void
    {
        $line = new OrderList([
            'product_price' => 3000, 'discount_type' => $type, 'discount_amount' => $amount, 'quantity' => $quantity, 'discount_value' => $percent,
        ]);

        $this->assertSame($expected, $line->discountValue());
    }

    public static function lines(): array
    {
        return [
            'percent of the line price' => ['percent', '50.00', 2, 3000.0],
            'old percent line already in taka' => ['percent', '700.00', 1, 700.0],
            'line from the old edit page' => ['percent', '60.00', 1, 60.0, 2],
            'fixed is per unit' => ['fixed', '50.00', 2, 100.0],
            'no discount' => [null, '0.00', 1, 0.0],
        ];
    }
}
