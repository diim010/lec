<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Enums\AttributeType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;

/**
 * Builds the dynamic "Characteristics" fields of a product from its attribute set.
 * Values live in products.attributes keyed by attribute code (translatable text: code → locale → text).
 */
final class AttributeFields
{
    /**
     * @return list<Component>
     */
    public static function forSet(int|string|null $attributeSetId): array
    {
        if (blank($attributeSetId)) {
            return [];
        }

        $set = AttributeSet::query()->find((int) $attributeSetId);
        if ($set === null) {
            return [];
        }

        $fields = [];

        $required = DB::table('catalog_attribute_set_attributes')->where('attribute_set_id', $set->id)->pluck('is_required', 'attribute_id');

        foreach ($set->attributes()->with('options')->get() as $attribute) {
            $fields[] = self::field($attribute, (bool) ($required[$attribute->id] ?? false));
        }

        return $fields;
    }

    private static function field(Attribute $attribute, bool $required): Component
    {
        $path = 'attributes.'.$attribute->code;
        $label = CatalogLookups::translated($attribute, 'name');
        $suffix = $attribute->unit_code;

        if ($attribute->is_translatable && in_array($attribute->type, [AttributeType::Text, AttributeType::Textarea], true)) {
            return Group::make(array_map(
                fn (string $locale): TextInput => TextInput::make("{$path}.{$locale}")
                    ->label("{$label} · ".strtoupper($locale))
                    ->required($required && $locale === CatalogLookups::defaultLocale()),
                CatalogLookups::locales(),
            ))->columnSpanFull();
        }

        return match ($attribute->type) {
            AttributeType::Textarea => Textarea::make($path)->label($label)->required($required)->rows(3)->columnSpanFull(),
            AttributeType::Number => TextInput::make($path)->label($label)->required($required)->numeric()->suffix($suffix),
            AttributeType::Boolean => Toggle::make($path)->label($label)->inline(false),
            AttributeType::Select => Select::make($path)->label($label)->required($required)->options(self::choices($attribute)),
            AttributeType::Multiselect => Select::make($path)->label($label)->required($required)->multiple()->options(self::choices($attribute)),
            AttributeType::Date => DatePicker::make($path)->label($label)->required($required),
            AttributeType::Color => ColorPicker::make($path)->label($label)->required($required),
            AttributeType::Text => TextInput::make($path)->label($label)->required($required)->suffix($suffix),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function choices(Attribute $attribute): array
    {
        return $attribute->options->mapWithKeys(fn ($o): array => [$o->code => CatalogLookups::translated($o, 'label')])->all();
    }
}
