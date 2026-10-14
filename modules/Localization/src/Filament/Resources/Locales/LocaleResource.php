<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Locales;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Localization\Domain\Models\Locale;
use Modules\Localization\Filament\Resources\Locales\Pages\ManageLocales;

final class LocaleResource extends Resource
{
    protected static ?string $model = Locale::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'native_name';

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.localization');
    }

    public static function getModelLabel(): string
    {
        return __('localization::locales.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::locales.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('code')->label(__('localization::fields.code'))->required()->maxLength(10)
                    ->regex('/^[a-z]{2,3}(-[A-Z]{2})?$/')->unique(ignoreRecord: true)->helperText('ru, en, de-AT'),
                Select::make('fallback_code')->label(__('localization::locales.fallback'))
                    ->options(fn (?Locale $record) => Locale::query()->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('native_name', 'code')),
                TextInput::make('name')->label(__('localization::fields.name'))->required()->maxLength(100),
                TextInput::make('native_name')->label(__('localization::locales.native_name'))->required()->maxLength(100),
                Toggle::make('is_active')->label(__('localization::fields.is_active'))->default(true),
                Toggle::make('is_rtl')->label(__('localization::locales.rtl')),
                Toggle::make('is_default')->label(__('localization::fields.is_default'))
                    ->helperText(__('localization::locales.default_hint')),
                TextInput::make('sort')->label(__('localization::fields.sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('code')->label(__('localization::fields.code'))->badge()->color('gray')->searchable(),
                TextColumn::make('native_name')->label(__('localization::locales.native_name'))->description(fn (Locale $r): string => $r->name)->searchable(['name', 'native_name']),
                TextColumn::make('fallback_code')->label(__('localization::locales.fallback'))->placeholder('—'),
                IconColumn::make('is_default')->label(__('localization::fields.is_default'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->alignCenter(),
                IconColumn::make('is_rtl')->label('RTL')->boolean()->falseIcon(null)->alignCenter(),
                ToggleColumn::make('is_active')->label(__('localization::fields.is_active'))
                    ->disabled(fn (Locale $r): bool => $r->is_default),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make()->hidden(fn (Locale $r): bool => ! $r->isDeletable()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLocales::route('/')];
    }
}
