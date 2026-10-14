<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;

/**
 * Decimal quantity helpers on numeric strings (bcmath, scale 4 = numeric(18,4)); never floats.
 * Input is bounded to 9 integer digits so no caller can overflow the column or the totals.
 */
final class Quantity
{
    public const SCALE = 4;

    public const PATTERN = '/^-?\d{1,9}(\.\d{1,4})?$/';

    public static function isValid(mixed $value, bool $signed = false): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }

        $value = (string) $value;

        return preg_match(self::PATTERN, $value) === 1 && ($signed || ! str_starts_with($value, '-'));
    }

    /**
     * @throws InventoryRuleViolation
     */
    public static function of(mixed $value, bool $signed = false): string
    {
        if (! self::isValid($value, $signed)) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_quantity'), 'invalid_quantity');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }

    /**
     * @throws InventoryRuleViolation
     */
    public static function positive(mixed $value): string
    {
        $quantity = self::of($value);

        if (bccomp($quantity, '0', self::SCALE) <= 0) {
            throw new InventoryRuleViolation(__('inventory::errors.quantity_must_be_positive'), 'invalid_quantity');
        }

        return $quantity;
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::SCALE);
    }

    public static function compare(string $a, string $b): int
    {
        return bccomp($a, $b, self::SCALE);
    }

    public static function isZero(string $a): bool
    {
        return bccomp($a, '0', self::SCALE) === 0;
    }

    public static function isPositive(string $a): bool
    {
        return bccomp($a, '0', self::SCALE) > 0;
    }

    public static function isNegative(string $a): bool
    {
        return bccomp($a, '0', self::SCALE) < 0;
    }

    public static function negate(string $a): string
    {
        return bcsub('0', $a, self::SCALE);
    }

    public static function min(string $a, string $b): string
    {
        return bccomp($a, $b, self::SCALE) <= 0 ? bcadd($a, '0', self::SCALE) : bcadd($b, '0', self::SCALE);
    }

    public static function max(string $a, string $b): string
    {
        return bccomp($a, $b, self::SCALE) >= 0 ? bcadd($a, '0', self::SCALE) : bcadd($b, '0', self::SCALE);
    }

    /**
     * "12.5000" => "12.5", "3.0000" => "3": for display and webhook-friendly payloads.
     */
    public static function format(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $text = bcadd((string) $value, '0', self::SCALE);

        return rtrim(rtrim($text, '0'), '.') ?: '0';
    }
}
