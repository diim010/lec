<?php

declare(strict_types=1);

namespace Modules\Tax\Support;

use ResourceBundle;

/**
 * ISO 3166-1 alpha-2 country options for tax zone members, named through the ICU region bundle
 * (Tax cannot read Localization's country table: modules only talk through public contracts).
 */
final class CountryNames
{
    /**
     * @return array<string, string> code => "DE — Germany"
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $bundle = ResourceBundle::create($locale, 'ICUDATA-region');
        $countries = $bundle instanceof ResourceBundle ? $bundle['Countries'] : null;

        $options = [];
        if ($countries instanceof ResourceBundle) {
            foreach ($countries as $code => $name) {
                if (is_string($code) && preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, ['ZZ', 'XA', 'XB'], true)) {
                    $options[$code] = "{$code} — {$name}";
                }
            }
        }

        ksort($options);

        return $options;
    }
}
