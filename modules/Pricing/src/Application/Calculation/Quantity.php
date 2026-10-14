<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

/**
 * Decimal-string comparisons for quantities (4 fractional digits, like pricing_prices.min_quantity).
 */
final class Quantity
{
    public static function isValid(string $quantity): bool
    {
        return preg_match('/^\d{1,14}(\.\d{1,4})?$/', $quantity) === 1 && bccomp($quantity, '0', 4) > 0;
    }

    public static function atLeast(string $quantity, string $threshold): bool
    {
        return bccomp($quantity, $threshold, 4) >= 0;
    }
}
