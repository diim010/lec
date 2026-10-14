<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Contracts;

use Closure;
use Modules\Pricing\Application\Data\PriceCalculation;

/**
 * One step of the price pipeline, tagged `pricing.calculation.stages` (ADR-0010). Stages run in ascending
 * priority(); built-ins use 10 (base), 20 (tiers), 30 (option modifiers), 40 (rules), 50 (currency fallback),
 * 90 (rounding). Client stages pick free numbers between them and must call $next($calculation).
 */
interface PriceCalculationStage
{
    public function priority(): int;

    /**
     * @param  Closure(PriceCalculation): PriceCalculation  $next
     */
    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation;
}
