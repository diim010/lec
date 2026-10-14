<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Domain\Enums\RoundingStrategy;

/**
 * "Psychological" rounding of auto-converted prices, configured per price list
 * (conversion.rounding):
 *
 *   {"strategy": "ending", "ending": 99}  → up to the next amount whose last two minor digits are 99 (12.30 → 12.99)
 *   {"strategy": "step",   "step": 50}    → nearest multiple of `step` minor units, half up (12.30 → 12.50)
 *
 * Zero stays zero and the result never drops below the input for "ending".
 */
final class PsychologicalRounding
{
    /**
     * @param  array<string, mixed>  $config
     */
    public static function apply(Money $money, array $config): Money
    {
        $strategy = RoundingStrategy::tryFrom((string) ($config['strategy'] ?? '')) ?? RoundingStrategy::None;

        if ($money->minor <= 0 || $strategy === RoundingStrategy::None) {
            return $money;
        }

        $minor = match ($strategy) {
            RoundingStrategy::Ending => self::toEnding($money->minor, (int) ($config['ending'] ?? 99)),
            RoundingStrategy::Step => self::toStep($money->minor, (int) ($config['step'] ?? 1)),
            RoundingStrategy::None => $money->minor,
        };

        return Money::ofMinor($minor, $money->currency, $money->scale);
    }

    private static function toEnding(int $minor, int $ending): int
    {
        $ending = max(0, min(99, $ending));
        $target = $minor - ($minor % 100) + $ending;

        return $target < $minor ? $target + 100 : $target;
    }

    private static function toStep(int $minor, int $step): int
    {
        if ($step <= 1) {
            return $minor;
        }

        return intdiv($minor + intdiv($step, 2), $step) * $step;
    }
}
