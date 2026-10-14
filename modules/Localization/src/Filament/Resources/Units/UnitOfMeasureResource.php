<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Units;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Localization\Domain\Enums\UnitDimension;
use Modules\Localization\Domain\Models\UnitOfMeasure;
use Modules\Localization\Filament\Resources\Units\Pages\ManageUnits;

final class UnitOfMeasureResource extends Resource
{
    protected static ?string $model = UnitOfMeasure::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'units';

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.localization');
    }

    public static function getModelLabel(): string
    {
        return __('localization::units.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::units.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->schema([
                TextInput::make('code')->label(__('localization::fields.code'))->required()->maxLength(16)->alphaDash()->unique(ignoreRecord: true),
                Select::make('dimension')->label(__('localization::units.dimension'))->options(UnitDimension::class)->default('count')->required()->live(),
                TextInput::make('precision')->label(__('localization::units.precision'))->numeric()->minValue(0)->maxValue(6)->default(0)
                    ->helperText(__('localization::units.precision_hint')),
            ]),
            Grid::make(2)->schema([
                Select::make('base_unit_id')->label(__('localization::units.base_unit'))
                    ->options(fn (Get $get, ?UnitOfMeasure $record) => UnitOfMeasure::query()
                        ->whereNull('base_unit_id')
                        ->where('dimension', $get('dimension'))
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                        ->get()->mapWithKeys(fn (UnitOfMeasure $u): array => [$u->id => "{$u->code} — {$u->name}"]))
                    ->placeholder(__('localization::units.is_base_unit')),
                TextInput::make('factor')->label(__('localization::units.factor'))->numeric()->rule('gt:0')->default('1')->required()
                    ->helperText(__('localization::units.factor_hint')),
            ]),
            TranslatableTabs::make('translations')->fields(fn (string $locale, bool $isDefault) => [
                Grid::make(2)->schema([
                    TextInput::make("name.{$locale}")->label(__('localization::fields.name'))->required($isDefault),
                    TextInput::make("symbol.{$locale}")->label(__('localization::units.symbol'))->required($isDefault)->maxLength(16),
                ]),
            ])->tracked(['name', 'symbol']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('baseUnit'))
            ->defaultGroup(Group::make('dimension')->label(__('localization::units.dimension'))->collapsible())
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('localization::fields.code'))->badge()->color('gray')->searchable(),
                TextColumn::make('name')->label(__('localization::fields.name')),
                TextColumn::make('symbol')->label(__('localization::units.symbol')),
                TextColumn::make('conversion')->label(__('localization::units.conversion'))
                    ->state(fn (UnitOfMeasure $r): ?string => $r->baseUnit ? "1 {$r->code} = ".rtrim(rtrim($r->factor, '0'), '.')." {$r->baseUnit->code}" : null)
                    ->placeholder(__('localization::units.is_base_unit'))->color('gray'),
                TextColumn::make('precision')->label(__('localization::units.precision'))->alignCenter(),
            ])
            ->filters([SelectFilter::make('dimension')->label(__('localization::units.dimension'))->options(UnitDimension::class)])
            ->recordActions([EditAction::make()->modalWidth('2xl'), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }
}
