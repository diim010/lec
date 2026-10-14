<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxClasses;

use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Tax\Domain\Enums\TaxClassKind;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Filament\Resources\TaxClasses\Pages\ManageTaxClasses;

final class TaxClassResource extends Resource
{
    protected static ?string $model = TaxClass::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 8;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('tax::navigation.group');
    }

    public static function getModelLabel(): string
    {
        return __('tax::classes.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tax::classes.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('code')->label(__('tax::fields.code'))->required()->maxLength(32)->alphaDash()
                    ->unique(ignoreRecord: true)->disabledOn('edit')->helperText('standard, reduced, zero'),
                ToggleButtons::make('kind')->label(__('tax::classes.kind'))->options(TaxClassKind::class)->inline()->required()->default('standard')
                    ->helperText(__('tax::classes.kind_hint')),
            ]),
            TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault) => [
                TextInput::make("name.{$locale}")->label(__('tax::fields.name'))->required($isDefault)->maxLength(150),
            ])->tracked(['name']),
            Grid::make(2)->schema([
                Toggle::make('is_active')->label(__('tax::fields.is_active'))->default(true),
                Toggle::make('is_default')->label(__('tax::fields.is_default'))->helperText(__('tax::classes.default_hint')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('rates'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')->label(__('tax::fields.name'))
                    ->description(fn (TaxClass $r): string => $r->code)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $q) => $q->where('code', 'ilike', "%{$search}%")->orWhereRaw('name::text ILIKE ?', ["%{$search}%"]),
                    )),
                TextColumn::make('kind')->label(__('tax::classes.kind'))->badge(),
                TextColumn::make('rates_count')->label(__('tax::classes.rates_count'))->alignCenter()
                    ->badge()->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray'),
                IconColumn::make('is_default')->label(__('tax::fields.is_default'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->trueColor('primary')->alignCenter(),
                ToggleColumn::make('is_active')->label(__('tax::fields.is_active'))->disabled(fn (TaxClass $r): bool => $r->is_default),
            ])
            ->filters([
                SelectFilter::make('kind')->label(__('tax::classes.kind'))->options(TaxClassKind::class),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make()->hidden(fn (TaxClass $r): bool => $r->is_default || $r->rates_count > 0),
            ])
            ->emptyStateIcon(Heroicon::OutlinedTag)
            ->emptyStateHeading(__('tax::classes.empty.heading'))
            ->emptyStateDescription(__('tax::classes.empty.description'))
            ->emptyStateActions([CreateAction::make()->modalWidth('3xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxClasses::route('/')];
    }
}
