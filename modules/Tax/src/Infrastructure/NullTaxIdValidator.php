<?php

declare(strict_types=1);

namespace Modules\Tax\Infrastructure;

use Modules\Tax\Application\Data\TaxIdValidationResult;
use Modules\Tax\Domain\Contracts\TaxIdValidator;

/**
 * Default binding when no validation service is configured.
 */
final class NullTaxIdValidator implements TaxIdValidator
{
    public function validate(string $countryCode, string $taxId): TaxIdValidationResult
    {
        return TaxIdValidationResult::unavailable();
    }
}
