<?php

declare(strict_types=1);

namespace Modules\Customer\Infrastructure;

use Illuminate\Support\Facades\DB;

/**
 * Country choices for address forms. Reads the Localization table by name: the Customer module
 * must not import Localization models, only its public contracts.
 */
final class CountryOptions
{
    /**
     * @return array<string, string> ISO code => localized name
     */
    public function active(): array
    {
        $locale = app()->getLocale();

        return DB::table('loc_countries')
            ->where('is_active', true)
            ->get(['code', 'name'])
            ->mapWithKeys(function (object $row) use ($locale): array {
                /** @var array<string, string> $names */
                $names = json_decode((string) $row->name, true) ?: [];

                return [$row->code => $names[$locale] ?? $names['en'] ?? (string) reset($names) ?: $row->code];
            })
            ->sort()
            ->all();
    }
}
