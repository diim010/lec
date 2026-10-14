<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Contracts;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Tax\Application\Data\TaxableDocument;
use Modules\Tax\Application\Data\TaxResult;

/**
 * Tax calculation for a whole document (ADR-0006). Bound to BuiltInTaxCalculator by default;
 * external providers (Avalara, TaxJar) are adapters bound in the container.
 */
interface TaxCalculator
{
    public function calculate(TaxableDocument $doc, CommerceContext $ctx): TaxResult;
}
