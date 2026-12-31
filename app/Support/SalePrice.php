<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A sale price of 0 means "no sale price": the product sells at its regular price, never for free.
 */
class SalePrice
{
    /**
     * The fixed discount to store. One that would bring the price down to 0 is no discount at all.
     */
    public static function fixedDiscount(float $regularPrice, float $discount): float
    {
        return $discount < $regularPrice ? max(0, $discount) : 0;
    }
}
