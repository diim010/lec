<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Closure;
use Modules\Pricing\Application\Calculation\Quantity;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Quantity tiers: the row with the highest min_quantity not above the ordered quantity wins.
 */
final class TierPriceStage implements PriceCalculationStage
{
    public function priority(): int
    {
        return 20;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        if ($calculation->sourceList === null || ! $calculation->hasPrice()) {
            return $next($calculation);
        }

        $tier = null;
        foreach ($calculation->data->rows($calculation->sourceList->id, $calculation->request->variantId) as $row) {
            if (Quantity::atLeast($calculation->request->quantity, $row->minQuantity)) {
                $tier = $row;
            }
        }

        if ($tier !== null) {
            $calculation->unit = $tier->price;
            $calculation->compareAt = $tier->compareAt;
            $calculation->record('tier', 'min_quantity '.$tier->minQuantity);
        }

        return $next($calculation);
    }
}
