<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options\Schemas;

use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Components\MoneyInput;
use Modules\Core\Filament\Components\TranslatableTabs;

/**
 * Layout plan (docs/ux/admin-ia.md §5.2)
 *
 *  Grid 3
 *  ├─ span 2: Section "Basics" (name / help text per locale, code, type buttons, type-specific limits)
 *  │          Section "Values" (table repeater, only for select/radio/swatch/checkbox)
 *  └─ span 1: Section "Settings" (active, sort) · Section "Usage" (edit only: products using the option)
 */
final class OptionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Group::make([self::basics(), self::values()])->columnSpan(['lg' => 2]),
                Group::make([self::settings(), self::usage()])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    /**
     * Keeps only the limits that belong to the chosen type and drops blank translations.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleanData(array $data): array
    {
        foreach (['name', 'help_text'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = CatalogLookups::filterTranslations((array) $data[$field]);
            }
        }

        if (isset($data['type'])) {
            $type = OptionType::from((string) ($data['type'] instanceof OptionType ? $data['type']->value : $data['type']));
            $allowed = match ($type) {
                OptionType::Text => ['max_length', 'regex'],
                OptionType::Number => ['min', 'max', 'step'],
                OptionType::Date => ['min_days', 'max_days'],
                OptionType::File => ['extensions', 'max_size_kb'],
                default => [],
            };

            $config = array_intersect_key((array) ($data['config'] ?? []), array_flip($allowed));
            $data['config'] = array_filter($config, fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
        }

        return $data;
    }

    private static function basics(): Section
    {
        return Section::make(__('catalog::options_ui.sections.basics'))
            ->schema([
                TranslatableTabs::make('content')
                    ->tracked(['name'])
                    ->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("name.{$locale}")->label(__('catalog::options_ui.fields.name'))->required($isDefault)->maxLength(150),
                        Textarea::make("help_text.{$locale}")->label(__('catalog::options_ui.fields.help_text'))->rows(2),
                    ]),
                TextInput::make('code')
                    ->label(__('catalog::options_ui.fields.code'))
                    ->required()
                    ->maxLength(64)
                    ->alphaDash()
                    ->unique('catalog_options', 'code', ignoreRecord: true)
                    ->disabledOn('edit')
                    ->helperText(__('catalog::options_ui.hints.code')),
                ToggleButtons::make('type')
                    ->label(__('catalog::options_ui.fields.type'))
                    ->options(OptionType::class)
                    ->default(OptionType::Select->value)
                    ->inline()
                    ->required()
                    ->live()
                    ->disabledOn('edit')
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? __('catalog::options_ui.hints.type_locked') : null),
                self::limits(),
            ]);
    }

    private static function limits(): Grid
    {
        $is = fn (OptionType $type): Closure => fn (Get $get): bool => CatalogLookups::scalar($get('type')) === $type->value;

        return Grid::make(['default' => 1, 'sm' => 3])->schema([
            TextInput::make('config.max_length')->label(__('catalog::options_ui.config.max_length'))->numeric()->integer()->minValue(1)->visible($is(OptionType::Text)),
            TextInput::make('config.regex')->label(__('catalog::options_ui.config.regex'))->maxLength(255)->visible($is(OptionType::Text))->columnSpan(['sm' => 2]),
            TextInput::make('config.min')->label(__('catalog::options_ui.config.min'))->numeric()->visible($is(OptionType::Number)),
            TextInput::make('config.max')->label(__('catalog::options_ui.config.max'))->numeric()->visible($is(OptionType::Number)),
            TextInput::make('config.step')->label(__('catalog::options_ui.config.step'))->numeric()->minValue(0)->visible($is(OptionType::Number)),
            TextInput::make('config.min_days')->label(__('catalog::options_ui.config.min_days'))->numeric()->integer()->visible($is(OptionType::Date)),
            TextInput::make('config.max_days')->label(__('catalog::options_ui.config.max_days'))->numeric()->integer()->visible($is(OptionType::Date)),
            TagsInput::make('config.extensions')->label(__('catalog::options_ui.config.extensions'))->placeholder('pdf, png')->visible($is(OptionType::File))->columnSpan(['sm' => 2]),
            TextInput::make('config.max_size_kb')->label(__('catalog::options_ui.config.max_size_kb'))->numeric()->integer()->minValue(1)->suffix('KB')->visible($is(OptionType::File)),
        ]);
    }

    private static function values(): Section
    {
        $locales = CatalogLookups::locales();

        return Section::make(__('catalog::options_ui.sections.values'))
            ->description(__('catalog::options_ui.sections.values_description'))
            ->visible(fn (Get $get): bool => OptionType::tryFrom((string) CatalogLookups::scalar($get('type')))?->hasValues() ?? false)
            ->schema([
                Repeater::make('values')
                    ->hiddenLabel()
                    ->relationship('values')
                    ->orderColumn('sort')
                    ->reorderable()
                    ->reorderableWithButtons()
                    ->addActionLabel(__('catalog::options_ui.values.add'))
                    ->defaultItems(0)
                    ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                        $data['price_amount'] = $data['price_modifier_amounts'][CatalogLookups::baseCurrency()] ?? null;

                        return $data;
                    })
                    ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::valueData($data, []))
                    ->mutateRelationshipDataBeforeSaveUsing(fn (array $data, Model $record): array => self::valueData($data, $record instanceof OptionValue ? (array) $record->price_modifier_amounts : []))
                    ->table([
                        ...array_map(fn (string $locale): TableColumn => TableColumn::make(__('catalog::options_ui.values.label', ['locale' => strtoupper($locale)]))->width('11rem'), $locales),
                        TableColumn::make(__('catalog::options_ui.values.code'))->width('8rem'),
                        TableColumn::make(__('catalog::options_ui.values.swatch'))->width('6rem'),
                        TableColumn::make(__('catalog::options_ui.values.price_modifier'))->width('10rem'),
                        TableColumn::make(__('catalog::options_ui.values.price_amount'))->width('9rem'),
                        TableColumn::make(__('catalog::options_ui.values.price_percent'))->width('7rem'),
                        TableColumn::make(__('catalog::options_ui.values.weight'))->width('7rem'),
                        TableColumn::make(__('catalog::options_ui.values.sku_suffix'))->width('8rem'),
                        TableColumn::make(__('catalog::options_ui.values.active'))->width('5rem')->alignCenter(),
                    ])
                    ->schema([
                        ...array_map(
                            fn (string $locale): TextInput => TextInput::make("label.{$locale}")->required($locale === CatalogLookups::defaultLocale())->maxLength(150),
                            $locales,
                        ),
                        TextInput::make('code')->required()->maxLength(64)->alphaDash(),
                        ColorPicker::make('swatch')->disabled(fn (Get $get): bool => CatalogLookups::scalar($get('../../type')) !== OptionType::Swatch->value)->dehydratedWhenHidden(),
                        Select::make('price_modifier_type')
                            ->options(PriceModifierType::class)
                            ->default(PriceModifierType::None->value)
                            ->selectablePlaceholder(false)
                            ->native(false)
                            ->live(),
                        MoneyInput::make('price_amount')
                            ->currency(fn (): string => CatalogLookups::baseCurrency())
                            ->allowNegative()
                            ->disabled(fn (Get $get): bool => CatalogLookups::scalar($get('price_modifier_type')) !== PriceModifierType::Fixed->value)
                            ->dehydratedWhenHidden(),
                        TextInput::make('price_modifier_percent')
                            ->numeric()
                            ->suffix('%')
                            ->disabled(fn (Get $get): bool => CatalogLookups::scalar($get('price_modifier_type')) !== PriceModifierType::Percent->value)
                            ->dehydratedWhenHidden(),
                        TextInput::make('weight_modifier_grams')->numeric()->integer()->default(0)->suffix(__('catalog::ui.units.grams')),
                        TextInput::make('sku_suffix')->maxLength(32)->extraInputAttributes(['style' => 'text-transform:uppercase']),
                        Toggle::make('is_active')->default(true)->inline(false),
                    ]),
            ]);
    }

    /**
     * Folds the virtual price field into the JSON column (other currencies stay untouched) and
     * clears modifier values that do not apply to the chosen type.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $existingAmounts
     * @return array<string, mixed>
     */
    private static function valueData(array $data, array $existingAmounts): array
    {
        $type = (string) (CatalogLookups::scalar($data['price_modifier_type'] ?? null) ?? PriceModifierType::None->value);
        $amount = $data['price_amount'] ?? null;
        unset($data['price_amount']);

        $data['label'] = CatalogLookups::filterTranslations((array) ($data['label'] ?? []));
        $data['price_modifier_type'] = $type;
        $data['price_modifier_percent'] = $type === PriceModifierType::Percent->value && filled($data['price_modifier_percent'] ?? null) ? $data['price_modifier_percent'] : null;
        $data['weight_modifier_grams'] = (int) ($data['weight_modifier_grams'] ?? 0);

        $amounts = $existingAmounts;
        if ($type === PriceModifierType::Fixed->value && $amount !== null) {
            $amounts[CatalogLookups::baseCurrency()] = (int) $amount;
        } else {
            unset($amounts[CatalogLookups::baseCurrency()]);
        }
        $data['price_modifier_amounts'] = $amounts === [] ? null : $amounts;

        return $data;
    }

    private static function settings(): Section
    {
        return Section::make(__('catalog::options_ui.sections.settings'))
            ->compact()
            ->schema([
                Toggle::make('is_active')->label(__('catalog::options_ui.fields.is_active'))->default(true),
                TextInput::make('sort')->label(__('catalog::options_ui.fields.sort'))->numeric()->integer()->default(0),
            ]);
    }

    private static function usage(): Section
    {
        return Section::make(__('catalog::options_ui.sections.usage'))
            ->compact()
            ->visibleOn('edit')
            ->schema([
                Callout::make(__('catalog::options_ui.usage.warning'))
                    ->warning()
                    ->visible(fn (?Option $record): bool => $record !== null && $record->productOptions()->exists()),
                Html::make(fn (?Option $record): HtmlString => self::usageList($record)),
            ]);
    }

    private static function usageList(?Option $option): HtmlString
    {
        if ($option === null) {
            return new HtmlString('');
        }

        $total = $option->productOptions()->count();
        if ($total === 0) {
            return new HtmlString('<p style="opacity:.7">'.e(__('catalog::options_ui.usage.none')).'</p>');
        }

        $items = Product::query()
            ->whereHas('productOptions', fn ($q) => $q->where('option_id', $option->id))
            ->orderBy('sku')
            ->limit(10)
            ->get()
            ->map(fn (Product $product): string => '<li><a class="fi-link" style="text-decoration:underline" href="'.e(ProductResource::getUrl('edit', ['record' => $product])).'">'
                .e(CatalogLookups::translated($product, 'name') ?: $product->sku).'</a> <span style="opacity:.6">'.e($product->sku).'</span></li>')
            ->implode('');

        $more = $total > 10 ? '<p style="opacity:.7;margin-top:.25rem">'.e(__('catalog::options_ui.usage.more', ['count' => $total - 10])).'</p>' : '';

        return new HtmlString('<p style="margin-bottom:.5rem">'.e(__('catalog::options_ui.used_in', ['count' => $total])).'</p><ul style="list-style:disc;padding-inline-start:1.25rem">'.$items.'</ul>'.$more);
    }
}
