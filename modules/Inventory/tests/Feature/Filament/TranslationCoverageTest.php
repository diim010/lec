<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Modules\Inventory\Filament\Actions\AdjustStockAction;

/**
 * Every literal translation key the Inventory screens, enums, errors and views use exists in both languages.
 *
 * @return list<string>
 */
function inventoryUiKeys(): array
{
    $keys = [];

    foreach (['src', 'resources'] as $directory) {
        foreach (File::allFiles(base_path("modules/Inventory/{$directory}")) as $file) {
            preg_match_all("/__\(\s*['\"](inventory::[a-z_]+\.[a-z0-9_.]*[a-z0-9_])['\"]/i", $file->getContents(), $matches);
            array_push($keys, ...$matches[1]);
        }
    }

    // Keys built from a variable (enum labels, reasons) are covered by listing the cases.
    foreach (['receipt', 'issue', 'transfer_in', 'transfer_out', 'adjustment', 'return', 'count'] as $case) {
        $keys[] = "inventory::enums.movement_type.{$case}";
    }
    foreach (['active', 'released', 'consumed', 'expired'] as $case) {
        $keys[] = "inventory::enums.reservation_status.{$case}";
    }
    foreach (['deny', 'allow'] as $case) {
        $keys[] = "inventory::enums.backorder_policy.{$case}";
        $keys[] = "inventory::enums.backorder_policy_hint.{$case}";
    }
    foreach (AdjustStockAction::REASONS as $reason) {
        $keys[] = "inventory::stock.reasons.{$reason}";
    }

    return array_values(array_unique($keys));
}

it('has ru and en strings for every translation key used by the Inventory module', function (string $locale) {
    $missing = array_values(array_filter(inventoryUiKeys(), fn (string $key): bool => ! Lang::hasForLocale($key, $locale)));

    expect(inventoryUiKeys())->not->toBeEmpty()->and($missing)->toBe([]);
})->with(['ru', 'en']);

it('keeps the English and Russian files in step', function () {
    foreach (File::files(base_path('modules/Inventory/lang/en')) as $file) {
        $en = array_keys(Arr::dot(require $file->getPathname()));
        $ru = array_keys(Arr::dot(require base_path('modules/Inventory/lang/ru/'.$file->getFilename())));

        expect($ru)->toEqualCanonicalizing($en, $file->getFilename());
    }
});
