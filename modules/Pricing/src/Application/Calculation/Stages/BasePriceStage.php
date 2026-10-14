<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Closure;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Finds the base price: the lowest tier of the variant in the selected list, then its parents,
 * then (auto_convert) the conversion source list. The list that supplied it becomes the source list
 * for tier lookup; currency conversion, if needed, happens later (CurrencyFallbackStage).
 */
final class BasePriceStage implements PriceCalculationStage
{
    public function priority(): int
    {
        return 10;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        foreach ($calculation->data->chain($calculation->list) as $candidate) {
            $rows = $calculation->data->rows($candidate->id, $calculation->request->variantId);

            if ($rows !== []) {
                $calculation->sourceList = $candidate;
                $calculation->unit = $rows[0]->price;
                $calculation->compareAt = $rows[0]->compareAt;
                $calculation->record('base', $candidate->code);

                return $next($calculation);
            }
        }

        $calculation->record('base', 'no explicit price');

        return $next($calculation);
    }
}
