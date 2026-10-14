<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Closure;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Final normalisation: amounts never go below zero, cash rounding of the currency applies
 * (CHF 0.05), and a compare-at price that is not above the unit price is dropped.
 */
final class RoundingStage implements PriceCalculationStage
{
    public function priority(): int
    {
        return 90;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        if (! $calculation->hasPrice()) {
            return $next($calculation);
        }

        $round = fn (?Money $money): ?Money => $money === null
            ? null
            : $calculation->data->roundCash($money->isNegative() ? Money::zero($money->currency, $money->scale) : $money);

        $calculation->unit = $round($calculation->unit);
        $calculation->original = $round($calculation->original ?? $calculation->unit);
        $calculation->compareAt = $round($calculation->compareAt);

        if ($calculation->compareAt !== null && ! $calculation->compareAt->isGreaterThan($calculation->unit)) {
            $calculation->compareAt = null;
        }

        $calculation->record('rounding');

        return $next($calculation);
    }
}
