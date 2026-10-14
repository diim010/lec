<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Closure;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Adds the price effect of selected options. Percent modifiers apply to the unit price after tiers
 * (never compounding); fixed ones arrive in the context currency (Catalog already converted them) and
 * are added right away, or deferred past the currency conversion when the working currency differs.
 */
final class OptionModifiersStage implements PriceCalculationStage
{
    public function priority(): int
    {
        return 30;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        if (! $calculation->hasPrice() || $calculation->request->modifiers === []) {
            return $next($calculation);
        }

        $base = $calculation->unit;
        $baseCompare = $calculation->compareAt;
        $working = $base->currency;

        foreach ($calculation->request->modifiers as $modifier) {
            if ($modifier->isNone()) {
                continue;
            }

            if ($modifier->type === PriceModifierType::Percent) {
                $calculation->unit = $calculation->unit->plus($modifier->amountFor($base));
                $calculation->compareAt = $calculation->compareAt?->plus($modifier->amountFor($baseCompare));

                continue;
            }

            $fixed = $modifier->fixed;
            if ($fixed === null) {
                continue;
            }

            if ($fixed->currency === $working && $fixed->scale === $base->scale) {
                $calculation->unit = $calculation->unit->plus($fixed);
                $calculation->compareAt = $calculation->compareAt?->plus($fixed);
            } else {
                $calculation->deferred[] = $fixed;
            }
        }

        $calculation->unit = self::nonNegative($calculation->unit);
        $calculation->record('modifiers', count($calculation->request->modifiers).' option modifier(s)');

        return $next($calculation);
    }

    private static function nonNegative(Money $money): Money
    {
        return $money->isNegative() ? Money::zero($money->currency, $money->scale) : $money;
    }
}
