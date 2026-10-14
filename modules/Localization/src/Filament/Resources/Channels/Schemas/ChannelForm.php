<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Channels\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Localization\Domain\Enums\ChannelType;
use Modules\Localization\Domain\Enums\TaxAddressBasis;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Domain\Models\Locale;

final class ChannelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Tabs::make('channel')
                ->columnSpan(['lg' => 2])
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make(__('localization::channels.tabs.general'))
                        ->icon(Heroicon::OutlinedIdentification)
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('code')->label(__('localization::fields.code'))->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)
                                    ->helperText('ru-store, eu-b2b'),
                                TextInput::make('hostname')->label(__('localization::channels.hostname'))->maxLength(255)->unique(ignoreRecord: true)
                                    ->helperText(__('localization::channels.hostname_hint'))
                                    ->dehydrateStateUsing(fn (?string $state): ?string => $state ? strtolower(trim($state)) : null),
                            ]),
                            TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault) => [
                                TextInput::make("name.{$locale}")->label(__('localization::fields.name'))->required($isDefault)->maxLength(150),
                            ])->tracked(['name']),
                            ToggleButtons::make('type')->label(__('localization::channels.type'))->options(ChannelType::class)->inline()->required()->default('storefront'),
                        ]),
                    Tab::make(__('localization::channels.tabs.locales'))
                        ->icon(Heroicon::OutlinedLanguage)
                        ->schema([
                            Fieldset::make(__('localization::channels.locales'))->columns(2)->schema([
                                CheckboxList::make('locales')->hiddenLabel()
                                    ->options(fn () => Locale::query()->where('is_active', true)->orderBy('sort')->pluck('native_name', 'code'))
                                    ->required()->live()->columns(2),
                                Select::make('default_locale')->label(__('localization::channels.default_locale'))
                                    ->options(fn (Get $get) => Locale::query()->whereIn('code', $get('locales') ?? [])->pluck('native_name', 'code'))
                                    ->required()->in(fn (Get $get): array => $get('locales') ?? []),
                            ]),
                            Fieldset::make(__('localization::channels.currencies'))->columns(2)->schema([
                                CheckboxList::make('currencies')->hiddenLabel()
                                    ->options(fn () => app(CurrencyProvider::class)->activeOptions())
                                    ->required()->live()->columns(2),
                                Select::make('default_currency')->label(__('localization::channels.default_currency'))
                                    ->options(fn (Get $get): array => array_intersect_key(app(CurrencyProvider::class)->activeOptions(), array_flip($get('currencies') ?? [])))
                                    ->required()->in(fn (Get $get): array => $get('currencies') ?? []),
                            ]),
                        ]),
                    Tab::make(__('localization::channels.tabs.tax'))
                        ->icon(Heroicon::OutlinedReceiptPercent)
                        ->schema([
                            Radio::make('tax_mode')->label(__('localization::channels.tax_mode'))->options(TaxMode::class)->descriptions(collect(TaxMode::cases())->mapWithKeys(fn (TaxMode $m): array => [$m->value => $m->getDescription()])->all())->default('inclusive')->required(),
                            ToggleButtons::make('tax_address_basis')->label(__('localization::channels.tax_address_basis'))->options(TaxAddressBasis::class)->inline()->default('shipping')->required()->live(),
                            Fieldset::make(__('localization::channels.origin_address'))
                                ->visible(fn (Get $get): bool => in_array($get('tax_address_basis'), ['origin', TaxAddressBasis::Origin], true))
                                ->columns(2)
                                ->schema([
                                    Select::make('origin_address.country_code')->label(__('localization::countries.label'))
                                        ->options(fn () => Country::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (Country $c): array => [$c->code => "{$c->code} — {$c->name}"]))
                                        ->searchable()->required(),
                                    TextInput::make('origin_address.city')->label(__('localization::countries.address_fields.city'))->required(),
                                    TextInput::make('origin_address.postcode')->label(__('localization::countries.address_fields.postcode')),
                                    TextInput::make('origin_address.line1')->label(__('localization::countries.address_fields.line1')),
                                ]),
                        ]),
                    Tab::make(__('localization::channels.tabs.shipping'))
                        ->icon(Heroicon::OutlinedTruck)
                        ->schema([
                            CheckboxList::make('country_codes')->label(__('localization::channels.countries'))
                                ->helperText(__('localization::channels.countries_hint'))
                                ->options(fn () => Country::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (Country $c): array => [$c->code => "{$c->code} — {$c->name}"]))
                                ->columns(3)->searchable()->bulkToggleable(),
                        ]),
                ]),
            Section::make(__('localization::channels.sections.status'))
                ->columnSpan(['lg' => 1])
                ->schema([
                    Toggle::make('is_active')->label(__('localization::fields.is_active'))->default(true),
                    Toggle::make('is_default')->label(__('localization::fields.is_default'))->helperText(__('localization::channels.default_hint')),
                ]),
        ]);
    }
}
