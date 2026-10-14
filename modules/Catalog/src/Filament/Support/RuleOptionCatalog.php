<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\OptionValue;

/**
 * The options a rule can talk about: those currently configured in the (unsaved) options repeater,
 * keyed by option code. Lets the rules builder react to options added a moment ago.
 */
final class RuleOptionCatalog
{
    /**
     * The product_options repeater state, read from anywhere in the form (absolute path from the
     * Livewire root, which includes the form's state path, usually "data").
     *
     * @return array<array-key, array<string, mixed>>|null
     */
    public static function rows(Get $get, Component $component): ?array
    {
        $root = $component->getRootContainer()->getStatePath();

        return $get(($root !== '' ? $root.'.' : '').'product_options', isAbsolute: true);
    }

    /**
     * @param  array<array-key, array<string, mixed>>|null  $rows  product_options form state
     * @return array<string, array{name: string, type: OptionType, values: array<string, string>}>
     */
    public static function fromState(?array $rows): array
    {
        $catalog = [];

        foreach ($rows ?? [] as $row) {
            $option = CatalogLookups::option($row['option_id'] ?? null);
            if ($option === null) {
                continue;
            }

            $allowed = array_map('intval', array_values((array) ($row['allowed_values'] ?? [])));
            $values = $option->values
                ->where('is_active', true)
                ->when($allowed !== [], fn ($values) => $values->whereIn('id', $allowed))
                ->mapWithKeys(fn (OptionValue $v): array => [$v->code => CatalogLookups::translated($v, 'label')])
                ->all();

            $catalog[$option->code] = ['name' => CatalogLookups::translated($option, 'name'), 'type' => $option->type, 'values' => $values];
        }

        return $catalog;
    }

    /**
     * @param  array<array-key, array<string, mixed>>|null  $rows
     * @return array<string, string>
     */
    public static function optionNames(?array $rows): array
    {
        return array_map(fn (array $entry): string => $entry['name'], self::fromState($rows));
    }

    /**
     * @param  array<array-key, array<string, mixed>>|null  $rows
     * @return array<string, string>
     */
    public static function valueChoices(?array $rows, ?string $optionCode): array
    {
        return $optionCode === null ? [] : (self::fromState($rows)[$optionCode]['values'] ?? []);
    }
}
