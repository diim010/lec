<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1;

/**
 * Validation rules for an address payload, reused by the nested address endpoints
 * and by the "addresses" array of the customer create endpoint.
 */
final class AddressRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function for(string $prefix = '', bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            $prefix.'label' => ['nullable', 'string', 'max:64'],
            $prefix.'first_name' => ['nullable', 'string', 'max:100'],
            $prefix.'last_name' => ['nullable', 'string', 'max:100'],
            $prefix.'company' => ['nullable', 'string', 'max:255'],
            $prefix.'line1' => [$required, 'string', 'max:255'],
            $prefix.'line2' => ['nullable', 'string', 'max:255'],
            $prefix.'city' => [$required, 'string', 'max:128'],
            $prefix.'region_code' => ['nullable', 'string', 'max:10'],
            $prefix.'postcode' => ['nullable', 'string', 'max:16'],
            $prefix.'country_code' => [$required, 'string', 'size:2', 'exists:loc_countries,code'],
            $prefix.'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            $prefix.'tax_id' => ['nullable', 'string', 'max:32'],
            $prefix.'is_default_billing' => ['sometimes', 'boolean'],
            $prefix.'is_default_shipping' => ['sometimes', 'boolean'],
        ];
    }
}
