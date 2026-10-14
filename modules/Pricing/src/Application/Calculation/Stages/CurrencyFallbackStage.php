<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Closure;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Pricing\Application\Calculation\PsychologicalRounding;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Converts a price computed in another currency into the context currency (PRC-002): the price came
 * from the conversion source list or the selected list is in a different currency. The list's markup
 * and psychological rounding apply when auto_convert is on; modifiers deferred by
 * OptionModifiersStage (already in the context currency) are added afterwards. When no rate exists the
 * line stays unpriced instead of being silently converted 1:1 (ADR-0004).
 */
final class CurrencyFallbackStage implements PriceCalculationStage
{
    public function priority(): int
    {
        return 50;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        if (! $calculation->hasPrice()) {
            return $next($calculation);
        }

        $target = $calculation->targetCurrency();
        $working = $calculation->unit->currency;

        if ($working !== $target) {
            try {
                $rate = $calculation->data->rate($working, $target);
            } catch (ExchangeRateNotFound $e) {
                $calculation->unit = null;
                $calculation->compareAt = null;
                $calculation->original = null;
                $calculation->record('currency', $e->getMessage());

                return $next($calculation);
            }

            $convert = fn (?Money $money): ?Money => $money === null ? null : $this->convert($calculation, $money, $rate);

            $original = $calculation->original ?? $calculation->unit;
            $calculation->unit = $convert($calculation->unit);
            $calculation->compareAt = $convert($calculation->compareAt);
            $calculation->original = $convert($original);
            $calculation->converted = true;
            $calculation->rate = $rate;
            $calculation->record('currency', "{$working} → {$target} @ {$rate->rate}");
        }

        if ($calculation->deferred !== []) {
            foreach ($calculation->deferred as $fixed) {
                $calculation->unit = $calculation->unit->plus($fixed);
                $calculation->original = $calculation->original?->plus($fixed);
                $calculation->compareAt = $calculation->compareAt?->plus($fixed);
            }
            $calculation->record('currency', 'deferred option modifiers added');
        }

        return $next($calculation);
    }

    private function convert(PriceCalculation $calculation, Money $money, ExchangeRateSnapshot $rate): Money
    {
        $converted = $calculation->data->convert($money, $rate);

        if (! $calculation->list->autoConvert) {
            return $converted;
        }

        if (bccomp($calculation->list->markupPercent, '0', 4) !== 0) {
            $converted = $converted->plus($converted->percentage($calculation->list->markupPercent));
        }

        return PsychologicalRounding::apply($converted, $calculation->list->rounding);
    }
}
