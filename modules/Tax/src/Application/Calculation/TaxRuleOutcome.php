<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

/**
 * What a matched rule does to a line's rate(s).
 */
final readonly class TaxRuleOutcome
{
    public function __construct(
        public string $rate,
        public bool $reverseCharge,
    ) {}
}
