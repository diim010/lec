<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\ValueObjects;

/**
 * EU VAT area members (ISO 3166-1 alpha-2; Greece uses EL only in VAT numbers, not here).
 */
final class EuCountries
{
    public const CODES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
        'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    public static function contains(?string $countryCode): bool
    {
        return $countryCode !== null && in_array(strtoupper($countryCode), self::CODES, true);
    }
}
