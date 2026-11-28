<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Tenancy\Domain\Models\Tenant;

/**
 * Optional custom domain: a hostname (no scheme, no path, no port), lowercase.
 */
final class ValidDomain implements ValidationRule
{
    /** RFC 1123 hostname; at least one dot is NOT required (internal hosts allowed). */
    private const HOSTNAME_PATTERN = '/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))*\.?$/i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || trim(is_string($value) ? $value : '') === '') {
            return;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            $fail(__('tenancy::validation.domain_format'));

            return;
        }

        $domain = Tenant::normalizeDomain((string) $value);

        if (preg_match(self::HOSTNAME_PATTERN, $domain) !== 1) {
            $fail(__('tenancy::validation.domain_format'));
        }
    }
}
