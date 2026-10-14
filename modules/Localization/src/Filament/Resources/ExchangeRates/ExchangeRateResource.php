<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\ExchangeRates;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Filament\Resources\ExchangeRates\Pages\ManageExchangeRates;

final class ExchangeRateResource extends Resource
{
    protected static ?string $model = ExchangeRate::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.localization');
    }

    public static function getModelLabel(): string
    {
        return __('localization::rates.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::rates.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $currencies = fn (): array => app(CurrencyProvider::class)->activeOptions();

        return $schema->components([
            Grid::make(3)->schema([
                Select::make('base_currency')->label(__('localization::rates.base'))->options($currencies)
                    ->default(fn (): string => app(CurrencyProvider::class)->base())->required()->live(),
                Select::make('quote_currency')->label(__('localization::rates.quote'))->options($currencies)->required()->different('base_currency'),
                TextInput::make('rate')->label(__('localization::rates.rate'))->required()->numeric()->rule('gt:0')
                    ->rule('decimal:0,8')
                    ->helperText(fn ($get): string => __('localization::rates.rate_hint', ['base' => $get('base_currency') ?: '…', 'quote' => $get('quote_currency') ?: '…'])),
            ]),
            DateTimePicker::make('valid_from')->label(__('localization::rates.valid_from'))->default(now())->required()->seconds(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('valid_from', 'desc')
            ->defaultGroup(Group::make('pair')->label(__('localization::rates.pair'))
                ->getTitleFromRecordUsing(fn (ExchangeRate $r): string => "{$r->base_currency} → {$r->quote_currency}")
                ->getKeyFromRecordUsing(fn (ExchangeRate $r): string => "{$r->base_currency}{$r->quote_currency}")
                ->orderQueryUsing(fn ($query, string $direction) => $query->orderBy('base_currency', $direction)->orderBy('quote_currency', $direction))
                ->collapsible())
            ->columns([
                TextColumn::make('valid_from')->label(__('localization::rates.valid_from'))->dateTime()->sortable(),
                TextColumn::make('base_currency')->label(__('localization::rates.base'))->badge()->color('gray'),
                TextColumn::make('quote_currency')->label(__('localization::rates.quote'))->badge()->color('gray'),
                TextColumn::make('rate')->label(__('localization::rates.rate'))->fontFamily('mono')->alignEnd()
                    ->formatStateUsing(fn (string $state): string => rtrim(rtrim($state, '0'), '.')),
                TextColumn::make('source')->label(__('localization::rates.source'))->badge()
                    ->color(fn (string $state): string => $state === 'manual' ? 'warning' : 'info'),
                TextColumn::make('fetched_at')->label(__('localization::rates.fetched_at'))->since()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('base_currency')->label(__('localization::rates.base'))->options(fn () => app(CurrencyProvider::class)->activeOptions()),
                SelectFilter::make('quote_currency')->label(__('localization::rates.quote'))->options(fn () => app(CurrencyProvider::class)->activeOptions()),
                SelectFilter::make('source')->label(__('localization::rates.source'))->options(['manual' => 'manual', 'cbr' => 'cbr', 'ecb' => 'ecb']),
            ])
            ->recordActions([
                DeleteAction::make()->visible(fn (ExchangeRate $r): bool => $r->source === 'manual'),
            ])
            ->emptyStateHeading(__('localization::rates.empty'))
            ->emptyStateIcon(Heroicon::OutlinedArrowTrendingUp);
    }

    public static function getPages(): array
    {
        return ['index' => ManageExchangeRates::route('/')];
    }
}
