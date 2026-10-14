<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Currencies;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Localization\Domain\Enums\RoundingMode;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Filament\Resources\Currencies\Pages\ManageCurrencies;

final class CurrencyResource extends Resource
{
    protected static ?string $model = Currency::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.localization');
    }

    public static function getModelLabel(): string
    {
        return __('localization::currencies.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::currencies.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->schema([
                TextInput::make('code')->label(__('localization::fields.code'))->required()->length(3)
                    ->regex('/^[A-Z]{3}$/')->unique(ignoreRecord: true)->disabledOn('edit')->helperText('ISO 4217'),
                TextInput::make('numeric_code')->label(__('localization::currencies.numeric_code'))->length(3)->numeric(),
                TextInput::make('symbol')->label(__('localization::currencies.symbol'))->required()->maxLength(8),
            ]),
            TranslatableTabs::make('name_translations')
                ->fields(fn (string $locale, bool $isDefault) => [
                    TextInput::make("name.{$locale}")->label(__('localization::fields.name'))->required($isDefault)->maxLength(100),
                ])
                ->tracked(['name']),
            Section::make(__('localization::currencies.rounding'))
                ->description(__('localization::currencies.rounding_hint'))
                ->columns(3)
                ->compact()
                ->schema([
                    Select::make('decimals')->label(__('localization::currencies.decimals'))
                        ->options([0 => '0 (JPY)', 1 => '1', 2 => '2 (RUB, EUR)', 3 => '3 (KWD)', 4 => '4'])->default(2)->required()
                        ->disabled(fn (?Currency $record): bool => (bool) $record?->is_base),
                    Select::make('rounding_mode')->label(__('localization::currencies.rounding_mode'))->options(RoundingMode::class)->default('half_up')->required(),
                    TextInput::make('cash_rounding_step')->label(__('localization::currencies.cash_step'))->numeric()->minValue(1)
                        ->helperText(__('localization::currencies.cash_step_hint')),
                ]),
            Grid::make(2)->schema([
                Toggle::make('is_active')->label(__('localization::fields.is_active'))->default(true),
                Toggle::make('is_base')->label(__('localization::currencies.is_base'))
                    ->helperText(__('localization::currencies.is_base_hint'))
                    ->disabled(fn (?Currency $record): bool => (bool) $record?->is_base),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('code')->label(__('localization::fields.code'))->badge()
                    ->color(fn (Currency $r): string => $r->is_base ? 'primary' : 'gray')->searchable(),
                TextColumn::make('name')->label(__('localization::fields.name'))->searchable(query: fn ($query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('symbol')->label(__('localization::currencies.symbol'))->alignCenter(),
                TextColumn::make('decimals')->label(__('localization::currencies.decimals'))->alignCenter(),
                TextColumn::make('cash_rounding_step')->label(__('localization::currencies.cash_step'))->placeholder('—')->alignCenter()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_base')->label(__('localization::currencies.is_base'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->trueColor('primary')->alignCenter(),
                ToggleColumn::make('is_active')->label(__('localization::fields.is_active'))->disabled(fn (Currency $r): bool => $r->is_base),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('localization::fields.is_active'))->default(true),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCurrencies::route('/')];
    }
}
