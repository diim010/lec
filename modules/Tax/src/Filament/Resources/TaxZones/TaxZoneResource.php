<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxZones;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Filament\Resources\TaxZones\Pages\CreateTaxZone;
use Modules\Tax\Filament\Resources\TaxZones\Pages\EditTaxZone;
use Modules\Tax\Filament\Resources\TaxZones\Pages\ListTaxZones;
use Modules\Tax\Support\CountryNames;

final class TaxZoneResource extends Resource
{
    protected static ?string $model = TaxZone::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('tax::navigation.group');
    }

    public static function getModelLabel(): string
    {
        return __('tax::zones.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tax::zones.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make(__('tax::zones.sections.zone'))
                ->columnSpan(['lg' => 2])
                ->schema([
                    TextInput::make('code')->label(__('tax::fields.code'))->required()->maxLength(64)->alphaDash()
                        ->unique(ignoreRecord: true)->disabledOn('edit')->helperText('RU, EU-DE, US-CA'),
                    TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault) => [
                        TextInput::make("name.{$locale}")->label(__('tax::fields.name'))->required($isDefault)->maxLength(150),
                    ])->tracked(['name']),
                ]),
            Section::make(__('tax::zones.sections.status'))
                ->columnSpan(['lg' => 1])
                ->schema([
                    Toggle::make('is_active')->label(__('tax::fields.is_active'))->default(true),
                    TextInput::make('priority')->label(__('tax::fields.priority'))->numeric()->integer()->default(0)->minValue(-32768)->maxValue(32767)
                        ->helperText(__('tax::zones.priority_hint')),
                ]),
            Section::make(__('tax::zones.members'))
                ->description(__('tax::zones.members_hint'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('members')
                        ->hiddenLabel()
                        ->relationship('members')
                        ->table([
                            TableColumn::make(__('tax::zones.country'))->markAsRequired(),
                            TableColumn::make(__('tax::zones.region')),
                            TableColumn::make(__('tax::zones.postcode')),
                        ])
                        ->schema([
                            Select::make('country_code')->label(__('tax::zones.country'))->options(fn (): array => CountryNames::options())->searchable()->required(),
                            TextInput::make('region_code')->label(__('tax::zones.region'))->maxLength(10)->placeholder('CA, MOW')
                                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                            TextInput::make('postcode_pattern')->label(__('tax::zones.postcode'))->maxLength(64)->placeholder('75*, 190000-199999')
                                ->helperText(__('tax::zones.postcode_hint')),
                        ])
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel(__('tax::zones.add_member'))
                        ->reorderable(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('members')->withCount('rates'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')->label(__('tax::fields.name'))
                    ->description(fn (TaxZone $r): string => $r->code)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $q) => $q->where('code', 'ilike', "%{$search}%")->orWhereRaw('name::text ILIKE ?', ["%{$search}%"]),
                    )),
                TextColumn::make('members_label')->label(__('tax::zones.members'))
                    ->state(fn (TaxZone $r): array => $r->members->map->label()->all())
                    ->badge()->color('gray')->limitList(4)->expandableLimitedList(),
                TextColumn::make('priority')->label(__('tax::fields.priority'))->alignCenter()->toggleable(),
                TextColumn::make('rates_count')->label(__('tax::zones.rates_count'))->alignCenter()
                    ->badge()->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray'),
                ToggleColumn::make('is_active')->label(__('tax::fields.is_active')),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('tax::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    DeleteAction::make()->hidden(fn (TaxZone $r): bool => $r->rates_count > 0),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMap)
            ->emptyStateHeading(__('tax::zones.empty.heading'))
            ->emptyStateDescription(__('tax::zones.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxZones::route('/'),
            'create' => CreateTaxZone::route('/create'),
            'edit' => EditTaxZone::route('/{record}/edit'),
        ];
    }
}
