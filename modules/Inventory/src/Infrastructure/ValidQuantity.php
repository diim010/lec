<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Validation rule for decimal quantities: plain decimals only (no exponent, no whitespace), 9 integer and 4
 * fractional digits at most. Positive by default; `signed` also allows negatives, `allowZero` allows 0.
 */
final readonly class ValidQuantity implements ValidationRule
{
    public function __construct(private bool $signed = false, private bool $allowZero = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = is_int($value) || is_float($value) ? (string) $value : $value;

        if (! Quantity::isValid($text, $this->signed)) {
            $fail(__('inventory::errors.invalid_quantity'));

            return;
        }

        if (! $this->allowZero && Quantity::isZero(Quantity::of($text, $this->signed))) {
            $fail(__('inventory::errors.quantity_must_be_positive'));
        }
    }
}
