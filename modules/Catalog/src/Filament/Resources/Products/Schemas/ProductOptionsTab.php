<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Catalog\Filament\Support\RuleOptionCatalog;
use Modules\Core\Filament\Components\MoneyInput;

/**
 * "Options" tab of the product form (configurable / bundle products only):
 * the options repeater (which library options, allowed values, per-value price overrides)
 * and the rules builder (requires / excludes / shows_if with an all/any condition group).
 */
final class ProductOptionsTab
{
    public static function make(): Tab
    {
        return Tab::make(__('catalog::products_ui.tabs.options'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->visible(fn (?Product $record): bool => $record?->type->supportsOptions() ?? false)
            ->schema([
                Callout::make(__('catalog::products_ui.options.regenerate_heading'))
                    ->description(__('catalog::products_ui.options.regenerate_description'))
                    ->info()
                    ->visible(fn (?Product $record): bool => $record?->type->hasSingleVariant() === false),
                self::optionsRepeater(),
                self::rulesSection(),
            ]);
    }

    private static function optionsRepeater(): Repeater
    {
        return Repeater::make('product_options')
            ->label(__('catalog::products_ui.options.title'))
            ->addActionLabel(__('catalog::products_ui.options.add'))
            ->itemLabel(function (array $state): string {
                $option = CatalogLookups::option($state['option_id'] ?? null);

                if ($option === null) {
                    return __('catalog::products_ui.options.new_option');
                }

                $count = count((array) ($state['allowed_values'] ?? []));
                $label = CatalogLookups::translated($option, 'name');

                return $option->type->hasValues() ? "{$label} · ".__('catalog::products_ui.options.values_count', ['count' => $count]) : $label;
            })
            ->collapsible()
            ->reorderableWithButtons()
            ->cloneable(false)
            ->defaultItems(0)
            ->columnSpanFull()
            ->schema([
                Select::make('option_id')
                    ->label(__('catalog::products_ui.options.option'))
                    ->options(fn (): array => CatalogLookups::optionLibrary())
                    ->searchable()
                    ->required()
                    ->live()
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        $set('allowed_values', array_keys(CatalogLookups::optionValueChoices($state)));
                        $set('default_value', null);
                        $set('value_prices', []);
                        $set('affects_variant', (bool) CatalogLookups::option($state)?->type->hasValues());
                    }),
                Grid::make(2)->schema([
                    Toggle::make('is_required')->label(__('catalog::products_ui.options.required'))->default(true)->inline(false),
                    Toggle::make('affects_variant')
                        ->label(__('catalog::products_ui.options.affects_variant'))
                        ->default(true)
                        ->inline(false)
                        ->disabled(fn (Get $get): bool => ! (CatalogLookups::option($get('option_id'))?->type->hasValues() ?? false))
                        ->dehydrated(),
                ]),
                CheckboxList::make('allowed_values')
                    ->label(__('catalog::products_ui.options.allowed_values'))
                    ->helperText(__('catalog::products_ui.options.allowed_values_hint'))
                    ->options(fn (Get $get): array => CatalogLookups::optionValueChoices($get('option_id')))
                    ->columns(['default' => 2, 'md' => 3])
                    ->bulkToggleable()
                    ->live()
                    ->visible(fn (Get $get): bool => CatalogLookups::option($get('option_id'))?->type->hasValues() ?? false),
                Select::make('default_value')
                    ->label(__('catalog::products_ui.options.default_value'))
                    ->options(fn (Get $get): array => array_intersect_key(
                        CatalogLookups::optionValueChoices($get('option_id')),
                        array_flip(array_map('intval', (array) $get('allowed_values'))),
                    ))
                    ->placeholder(__('catalog::products_ui.options.no_default'))
                    ->visible(fn (Get $get): bool => CatalogLookups::option($get('option_id'))?->type->hasValues() ?? false),
                Section::make(__('catalog::products_ui.options.price_overrides'))
                    ->description(__('catalog::products_ui.options.price_overrides_hint'))
                    ->compact()
                    ->collapsible()
                    ->collapsed(fn (Get $get): bool => blank($get('value_prices')))
                    ->visible(fn (Get $get): bool => CatalogLookups::option($get('option_id'))?->type->hasValues() ?? false)
                    ->schema([
                        Repeater::make('value_prices')
                            ->hiddenLabel()
                            ->addActionLabel(__('catalog::products_ui.options.add_override'))
                            ->defaultItems(0)
                            ->table([
                                TableColumn::make(__('catalog::products_ui.options.value')),
                                TableColumn::make(__('catalog::options_ui.fields.price_modifier')),
                                TableColumn::make(__('catalog::options_ui.fields.amount'))->width('11rem'),
                                TableColumn::make(__('catalog::options_ui.fields.percent'))->width('8rem'),
                            ])
                            ->schema([
                                Select::make('option_value_id')
                                    ->label(__('catalog::products_ui.options.value'))
                                    ->options(fn (Get $get): array => array_intersect_key(
                                        CatalogLookups::optionValueChoices($get('../../option_id')),
                                        array_flip(array_map('intval', (array) $get('../../allowed_values'))),
                                    ))
                                    ->required(),
                                Select::make('type')
                                    ->label(__('catalog::options_ui.fields.price_modifier'))
                                    ->options(PriceModifierType::class)
                                    ->default(PriceModifierType::Fixed->value)
                                    ->required()
                                    ->live(),
                                MoneyInput::make('amount')
                                    ->label(__('catalog::options_ui.fields.amount'))
                                    ->currency(fn (): string => CatalogLookups::baseCurrency())
                                    ->allowNegative()
                                    ->disabled(fn (Get $get): bool => CatalogLookups::scalar($get('type')) !== PriceModifierType::Fixed->value)
                                    ->dehydratedWhenHidden(),
                                TextInput::make('percent')
                                    ->label(__('catalog::options_ui.fields.percent'))
                                    ->numeric()
                                    ->suffix('%')
                                    ->disabled(fn (Get $get): bool => CatalogLookups::scalar($get('type')) !== PriceModifierType::Percent->value)
                                    ->dehydratedWhenHidden(),
                            ]),
                    ]),
            ]);
    }

    private static function rulesSection(): Section
    {
        return Section::make(__('catalog::products_ui.rules.title'))
            ->description(__('catalog::products_ui.rules.description'))
            ->collapsible()
            ->columnSpanFull()
            ->schema([
                Callout::make(__('catalog::products_ui.rules.hidden_heading'))
                    ->description(fn (Get $get): string => __('catalog::products_ui.rules.hidden_description', ['count' => (int) $get('hidden_rules')]))
                    ->warning()
                    ->visible(fn (Get $get): bool => (int) $get('hidden_rules') > 0),
                Hidden::make('hidden_rules')->dehydrated(false),
                Builder::make('option_rules')
                    ->hiddenLabel()
                    ->blocks(array_map(self::ruleBlock(...), OptionRuleType::cases()))
                    ->blockPickerColumns(3)
                    ->addActionLabel(__('catalog::products_ui.rules.add'))
                    ->collapsible()
                    ->reorderableWithButtons()
                    ->cloneable(false)
                    ->blockNumbers(false)
                    ->columnSpanFull(),
            ]);
    }

    private static function ruleBlock(OptionRuleType $type): Block
    {
        $options = fn (Get $get, Component $component): array => RuleOptionCatalog::optionNames(RuleOptionCatalog::rows($get, $component));

        return Block::make($type->value)
            ->label(fn (?array $state): string => self::ruleSummary($type, $state['data'] ?? $state ?? []))
            ->icon(match ($type) {
                OptionRuleType::Requires => Heroicon::OutlinedExclamationCircle,
                OptionRuleType::Excludes => Heroicon::OutlinedNoSymbol,
                OptionRuleType::ShowsIf => Heroicon::OutlinedEye,
            })
            ->schema([
                Hidden::make('rule_id'),
                Callout::make($type->getLabel())->description($type->getDescription())->color($type->getColor())->columnSpanFull(),
                Section::make(__('catalog::products_ui.rules.condition'))
                    ->compact()
                    ->schema([
                        ToggleButtons::make('match')
                            ->label(__('catalog::products_ui.rules.match'))
                            ->options(['all' => __('catalog::products_ui.rules.match_all'), 'any' => __('catalog::products_ui.rules.match_any')])
                            ->default('all')
                            ->inline()
                            ->grouped()
                            ->live()
                            ->visible(fn (Get $get): bool => count((array) $get('conditions')) > 1),
                        Repeater::make('conditions')
                            ->hiddenLabel()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->live()
                            ->addActionLabel(__('catalog::products_ui.rules.add_condition'))
                            ->schema([
                                Grid::make(['default' => 1, 'md' => 3])->schema([
                                    Select::make('option')
                                        ->label(__('catalog::products_ui.rules.option'))
                                        ->options($options)
                                        ->required()
                                        ->live(),
                                    Select::make('operator')
                                        ->label(__('catalog::products_ui.rules.operator'))
                                        ->options([
                                            'in' => __('catalog::products_ui.rules.operators.in'),
                                            'not_in' => __('catalog::products_ui.rules.operators.not_in'),
                                            'filled' => __('catalog::products_ui.rules.operators.filled'),
                                            'empty' => __('catalog::products_ui.rules.operators.empty'),
                                            'gt' => __('catalog::products_ui.rules.operators.gt'),
                                            'gte' => __('catalog::products_ui.rules.operators.gte'),
                                            'lt' => __('catalog::products_ui.rules.operators.lt'),
                                            'lte' => __('catalog::products_ui.rules.operators.lte'),
                                        ])
                                        ->default('in')
                                        ->required()
                                        ->live(),
                                    Select::make('values')
                                        ->label(__('catalog::products_ui.rules.values'))
                                        ->multiple()
                                        ->options(fn (Get $get, Component $component): array => RuleOptionCatalog::valueChoices(RuleOptionCatalog::rows($get, $component), $get('option')))
                                        ->required()
                                        ->visible(fn (Get $get): bool => in_array($get('operator'), ['in', 'not_in'], true)),
                                    TextInput::make('value')
                                        ->label(__('catalog::products_ui.rules.value'))
                                        ->numeric()
                                        ->required()
                                        ->visible(fn (Get $get): bool => in_array($get('operator'), ['gt', 'gte', 'lt', 'lte'], true)),
                                ]),
                            ]),
                    ]),
                Section::make(__('catalog::products_ui.rules.target'))
                    ->compact()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Select::make('target_option')
                            ->label(__('catalog::products_ui.rules.target_option'))
                            ->options($options)
                            ->required()
                            ->live(),
                        Select::make('target_values')
                            ->label(__('catalog::products_ui.rules.target_values'))
                            ->helperText(__('catalog::products_ui.rules.target_values_hint'))
                            ->multiple()
                            ->options(fn (Get $get, Component $component): array => RuleOptionCatalog::valueChoices(RuleOptionCatalog::rows($get, $component), $get('target_option')))
                            ->visible(fn (Get $get, Component $component): bool => ! empty(RuleOptionCatalog::valueChoices(RuleOptionCatalog::rows($get, $component), $get('target_option')))),
                    ]),
                Section::make(__('catalog::products_ui.rules.message'))
                    ->compact()
                    ->collapsible()
                    ->collapsed()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        ...array_map(
                            fn (string $locale): TextInput => TextInput::make("message.{$locale}")->label(strtoupper($locale))->maxLength(255),
                            CatalogLookups::locales(),
                        ),
                        Toggle::make('is_active')->label(__('catalog::products_ui.rules.active'))->default(true)->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Human-readable one-liner for the collapsed block header.
     *
     * @param  array<string, mixed>  $data
     */
    private static function ruleSummary(OptionRuleType $type, array $data): string
    {
        $conditions = collect((array) ($data['conditions'] ?? []))
            ->map(fn (array $c): string => trim(($c['option'] ?? '?').' '.__('catalog::products_ui.rules.operators.'.($c['operator'] ?? 'in')).' '.implode(', ', (array) ($c['values'] ?? [])).($c['value'] ?? '')))
            ->implode(($data['match'] ?? 'all') === 'any' ? ' '.__('catalog::products_ui.rules.or').' ' : ' '.__('catalog::products_ui.rules.and').' ');

        $target = ($data['target_option'] ?? '?').(filled($data['target_values'] ?? null) ? ' ('.implode(', ', (array) $data['target_values']).')' : '');

        return __('catalog::products_ui.rules.summary.'.$type->value, ['target' => $target, 'condition' => $conditions]);
    }
}
