<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Catalog\Application\Data\OptionValueDefinition;
use Modules\Catalog\Application\Data\ResolvedConfiguration;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Catalog\Filament\Support\ConfiguratorState;
use Modules\Core\Domain\Contracts\CurrencyProvider;

/**
 * Slide-over that lets a manager click through the storefront configurator of a product: the left
 * side is a live form built from the product's options (following shows_if / allowed values from the
 * resolver), the right side is the ResolvedConfiguration (SKU, validity, errors, modifiers, weight).
 * Nothing is saved.
 */
final class ConfiguratorPreviewAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'configurator';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('catalog::products_ui.configurator.action'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('gray')
            ->slideOver()
            ->modalWidth(Width::FourExtraLarge)
            ->modalHeading(__('catalog::products_ui.configurator.heading'))
            ->modalDescription(__('catalog::products_ui.configurator.description'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('catalog::products_ui.configurator.close'))
            ->schema(fn (Product $record): array => [
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Group::make([
                        Grid::make(2)->schema([
                            Select::make('currency')
                                ->label(__('catalog::products_ui.configurator.currency'))
                                ->options(fn (): array => app(CurrencyProvider::class)->activeOptions())
                                ->default(fn (): string => CatalogLookups::baseCurrency())
                                ->native(false)
                                ->selectablePlaceholder(false)
                                ->live(),
                            TextInput::make('quantity')
                                ->label(__('catalog::products_ui.configurator.quantity'))
                                ->numeric()
                                ->minValue(0)
                                ->default(1)
                                ->live(onBlur: true),
                        ]),
                        Group::make(fn (Get $get): array => self::optionFields($record, $get)),
                    ])->columnSpan(1),
                    Section::make(__('catalog::products_ui.configurator.result'))
                        ->compact()
                        ->columnSpan(1)
                        ->schema([Group::make(fn (Get $get): array => self::summary(self::resolved($record, $get)))]),
                ]),
            ]);
    }

    private static function resolved(Product $product, Get $get): ResolvedConfiguration
    {
        return ConfiguratorState::resolve(
            $product,
            (array) $get('selections'),
            (string) ($get('currency') ?: CatalogLookups::baseCurrency()),
            (string) ($get('quantity') ?? '1'),
        );
    }

    /**
     * @return list<Component>
     */
    private static function optionFields(Product $product, Get $get): array
    {
        $resolved = self::resolved($product, $get);
        $fields = [];

        foreach (ConfiguratorState::definitions($product) as $option) {
            $state = $resolved->optionStates[$option->code] ?? null;
            if ($state !== null && ! $state->visible) {
                continue;
            }

            $fields[] = self::field($option, $state === null ? $option->isRequired : $state->required, $state?->allowedValues);
        }

        return $fields;
    }

    /**
     * @param  list<string>|null  $allowed
     */
    private static function field(OptionDefinition $option, bool $required, ?array $allowed): Component
    {
        $path = 'selections.'.$option->code;
        $label = $option->nameFor(app()->getLocale(), CatalogLookups::defaultLocale());
        $choices = self::choices($option);
        $disable = fn (string $value): bool => $allowed !== null && ! in_array($value, $allowed, true);

        $field = match ($option->type) {
            OptionType::Select => Select::make($path)->options($choices)->native(false)->disableOptionWhen($disable),
            OptionType::Radio => Radio::make($path)->options($choices)->disableOptionWhen($disable),
            OptionType::Swatch => ToggleButtons::make($path)
                ->options($choices)
                ->inline()
                ->colors(self::swatchColors($option))
                ->disableOptionWhen($disable),
            OptionType::Checkbox => CheckboxList::make($path)->options($choices)->columns(2)->disableOptionWhen($disable),
            OptionType::Number => TextInput::make($path)->numeric()
                ->minValue(isset($option->config['min']) ? (float) $option->config['min'] : null)
                ->maxValue(isset($option->config['max']) ? (float) $option->config['max'] : null),
            OptionType::Date => DatePicker::make($path)->native(false),
            OptionType::Text, OptionType::File => TextInput::make($path)
                ->maxLength(isset($option->config['max_length']) ? (int) $option->config['max_length'] : null),
        };

        return $field->label($label)->required($required)->live(onBlur: ! $option->type->hasValues() && $option->type !== OptionType::Date);
    }

    /**
     * @return array<string, string>
     */
    private static function choices(OptionDefinition $option): array
    {
        $locale = app()->getLocale();

        return collect($option->values)
            ->mapWithKeys(fn (OptionValueDefinition $v): array => [$v->code => $v->labelFor($locale, CatalogLookups::defaultLocale())])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function swatchColors(OptionDefinition $option): array
    {
        $colors = [];

        foreach ($option->values as $value) {
            if (filled($value->swatch) && preg_match('/^#[0-9a-f]{3,8}$/i', $value->swatch) === 1) {
                $colors[$value->code] = Color::hex($value->swatch);
            }
        }

        return $colors;
    }

    /**
     * @return list<Component>
     */
    private static function summary(ResolvedConfiguration $resolved): array
    {
        $components = [
            Text::make($resolved->isValid ? __('catalog::products_ui.configurator.valid') : __('catalog::products_ui.configurator.invalid'))
                ->badge()
                ->color($resolved->isValid ? 'success' : 'danger')
                ->icon($resolved->isValid ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle),
            Text::make($resolved->sku ?? '—')->fontFamily(FontFamily::Mono)->weight(FontWeight::Bold)->copyable($resolved->sku !== null),
        ];

        if ($resolved->errors !== []) {
            $components[] = Callout::make(__('catalog::products_ui.configurator.errors'))
                ->danger()
                ->footer([UnorderedList::make(array_map(fn ($error): string => $error->message, $resolved->errors))]);
        }

        if ($resolved->options !== []) {
            $components[] = UnorderedList::make(array_map(
                fn ($selected): string => $selected->label.': '.implode(', ', (array) $selected->valueLabel).($selected->priceModifier !== null ? ' ('.($selected->priceModifier->isNegative() ? '' : '+').$selected->priceModifier->format().')' : ''),
                $resolved->options,
            ));
        }

        $modifiers = array_filter($resolved->priceModifiers, fn (OptionPriceModifier $m): bool => $m->type === PriceModifierType::Percent && $m->percent !== null);
        foreach ($modifiers as $modifier) {
            $components[] = Text::make($modifier->option.' / '.$modifier->value.': '.$modifier->percent.'%')->color('gray');
        }

        $components[] = Text::make(__('catalog::products_ui.configurator.weight', ['grams' => $resolved->weightGrams]))->color('gray');

        if ($resolved->unitPrice !== null) {
            $components[] = Text::make(__('catalog::products_ui.configurator.price', ['price' => $resolved->unitPrice->format()]))->weight(FontWeight::Bold);
        }

        if ($resolved->availability !== null) {
            $components[] = Text::make($resolved->availability->inStock ? __('catalog::products_ui.configurator.in_stock', ['qty' => $resolved->availability->availableQuantity]) : __('catalog::products_ui.configurator.out_of_stock'))
                ->badge()
                ->color($resolved->availability->inStock ? 'success' : 'warning');
        }

        return $components;
    }
}
