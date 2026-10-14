<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/**
 * Every literal translation key used by the Catalog admin screens exists in both languages.
 *
 * @return list<string>
 */
function catalogUiKeys(): array
{
    $keys = [];

    foreach (File::allFiles(base_path('modules/Catalog/src/Filament')) as $file) {
        preg_match_all("/__\(\s*['\"](catalog::[a-z_]+\.[a-z0-9_.]*[a-z0-9_])['\"]/i", $file->getContents(), $matches);
        array_push($keys, ...$matches[1]);
    }

    return array_values(array_unique($keys));
}

it('has ru and en strings for every translation key of the Catalog screens', function (string $locale) {
    $missing = array_values(array_filter(catalogUiKeys(), fn (string $key): bool => ! Lang::hasForLocale($key, $locale)));

    expect(catalogUiKeys())->not->toBeEmpty()->and($missing)->toBe([]);
})->with(['ru', 'en']);
