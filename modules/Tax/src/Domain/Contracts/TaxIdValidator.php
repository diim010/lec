<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Contracts;

use Modules\Tax\Application\Data\TaxIdValidationResult;

interface TaxIdValidator
{
    /**
     * Checks a VAT/tax id. Never throws for provider outages: returns status "unavailable".
     */
    public function validate(string $countryCode, string $taxId): TaxIdValidationResult;
}
