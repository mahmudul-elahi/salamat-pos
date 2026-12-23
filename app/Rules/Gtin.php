<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The barcode number printed on the box (EAN, UPC or GTIN-14). The last digit is calculated
 * from the others, so a mistyped number is caught here instead of being refused by Google.
 */
class Gtin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(\d{8}|\d{12,14})$/', $value) !== 1) {
            $fail('A barcode has 8, 12, 13 or 14 digits.');

            return;
        }

        if (! $this->hasValidCheckDigit($value)) {
            $fail('This barcode is not valid. Check the number printed on the box.');
        }
    }

    private function hasValidCheckDigit(string $value): bool
    {
        $sum = 0;

        foreach (array_reverse(str_split(substr($value, 0, -1))) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($value, -1);
    }
}
