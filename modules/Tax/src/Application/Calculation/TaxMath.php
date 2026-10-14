<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Modules\Localization\Domain\Enums\TaxMode;

/**
 * Pure integer/decimal tax arithmetic on minor units (no floats, no I/O).
 *
 * exclusive: tax = round(base x rate); compound rates use base + previous taxes.
 * inclusive: net = round(gross / (1 + sum of effective rates)); the last tax absorbs the rounding
 *            remainder so that net + tax = gross exactly (ADR-0006 §3).
 *
 * @phpstan-type Part array{base: int, tax: int}
 * @phpstan-type Computation array{net: int, tax: int, gross: int, parts: list<Part>}
 */
final class TaxMath
{
    /**
     * @param  list<EffectiveRate>  $rates  ordered by priority
     * @return Computation
     */
    public static function compute(TaxMode $mode, int $amount, array $rates): array
    {
        if ($rates === []) {
            return ['net' => $amount, 'tax' => 0, 'gross' => $amount, 'parts' => []];
        }

        if ($mode === TaxMode::Exclusive) {
            $parts = self::exclusiveParts($amount, $rates);

            return self::finish($amount, $parts);
        }

        $net = self::netFromGross($amount, $rates);
        $parts = self::exclusiveParts($net, $rates);

        if (self::grossIsPreserved($rates)) {
            $remainder = $amount - $net - array_sum(array_column($parts, 'tax'));
            $parts[array_key_last($parts)]['tax'] += $remainder;

            return ['net' => $net, 'tax' => $amount - $net, 'gross' => $amount, 'parts' => $parts];
        }

        return self::finish($net, $parts);
    }

    /**
     * True when the charged rates equal the rates embedded in the price (nothing was zeroed/overridden).
     *
     * @param  list<EffectiveRate>  $rates
     */
    public static function grossIsPreserved(array $rates): bool
    {
        foreach ($rates as $rate) {
            if (! BigDecimal::of($rate->rate)->isEqualTo($rate->listRate)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<EffectiveRate>  $rates
     * @return list<Part>
     */
    public static function exclusiveParts(int $net, array $rates): array
    {
        $parts = [];
        $previousTax = 0;

        foreach ($rates as $rate) {
            $base = $rate->compound ? $net + $previousTax : $net;
            $tax = self::percentOf($base, $rate->rate);
            $parts[] = ['base' => $base, 'tax' => $tax];
            $previousTax += $tax;
        }

        return $parts;
    }

    /**
     * @param  list<EffectiveRate>  $rates
     */
    private static function netFromGross(int $gross, array $rates): int
    {
        $sum = BigDecimal::zero();

        foreach ($rates as $rate) {
            $share = BigDecimal::of($rate->listRate)->withPointMovedLeft(2);
            $part = $rate->compound ? $share->multipliedBy(BigDecimal::one()->plus($sum)) : $share;
            $sum = $sum->plus($part);
        }

        return BigDecimal::of($gross)->dividedBy(BigDecimal::one()->plus($sum), 0, RoundingMode::HalfUp)->toInt();
    }

    private static function percentOf(int $base, string $rate): int
    {
        return BigDecimal::of($base)->multipliedBy($rate)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * @param  list<Part>  $parts
     * @return Computation
     */
    private static function finish(int $net, array $parts): array
    {
        $tax = array_sum(array_column($parts, 'tax'));

        return ['net' => $net, 'tax' => $tax, 'gross' => $net + $tax, 'parts' => $parts];
    }
}
