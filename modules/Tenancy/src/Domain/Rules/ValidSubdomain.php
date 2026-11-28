<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Tenancy\Domain\Models\Tenant;

/**
 * A subdomain must be an RFC 1123 DNS label and must not be a reserved platform name.
 */
final class ValidSubdomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('tenancy::validation.subdomain_format'));

            return;
        }

        $subdomain = Tenant::normalizeSubdomain((string) $value);

        if (preg_match(Tenant::SUBDOMAIN_PATTERN, $subdomain) !== 1) {
            $fail(__('tenancy::validation.subdomain_format'));

            return;
        }

        if (in_array($subdomain, Tenant::RESERVED_SUBDOMAINS, true)) {
            $fail(__('tenancy::validation.subdomain_reserved'));
        }
    }
}
