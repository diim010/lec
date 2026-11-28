<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Distributor code: letters, digits, dash, underscore; must start with a letter or digit.
 * Trimmed before checking; case is not significant (stored lowercase).
 */
final class ValidDistributorCode implements ValidationRule
{
    private const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('tenancy::validation.code_format'));

            return;
        }

        $code = trim((string) $value);

        if (preg_match(self::PATTERN, $code) !== 1) {
            $fail(__('tenancy::validation.code_format'));
        }
    }
}
