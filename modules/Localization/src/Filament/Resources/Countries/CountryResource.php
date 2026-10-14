<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Countries;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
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
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Filament\Resources\Countries\Pages\EditCountry;
use Modules\Localization\Filament\Resources\Countries\Pages\ListCountries;
use Modules\Localization\Filament\Resources\Countries\RelationManagers\RegionsRelationManager;

final class CountryResource extends Resource
{
    protected static ?string $model = Country::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'code';

    public const ADDRESS_FIELDS = ['line1', 'line2', 'city', 'region', 'postcode'];

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.localization');
    }

    public static function getModelLabel(): string
    {
        return __('localization::countries.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::countries.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $fields = array_combine(self::ADDRESS_FIELDS, array_map(fn (string $f): string => __('localization::countries.address_fields.'.$f), self::ADDRESS_FIELDS));

        return $schema->columns(3)->components([
            Section::make(__('localization::countries.sections.country'))
                ->columnSpan(['lg' => 2])
                ->schema([
                    Grid::make(['default' => 2, 'md' => 4])->schema([
                        TextInput::make('code')->label('ISO-2')->required()->length(2)->regex('/^[A-Z]{2}$/')->unique(ignoreRecord: true)->disabledOn('edit'),
                        TextInput::make('iso3')->label('ISO-3')->length(3),
                        TextInput::make('numeric_code')->label(__('localization::currencies.numeric_code'))->length(3),
                        TextInput::make('phone_code')->label(__('localization::countries.phone_code'))->maxLength(8)->prefix('+')
                            ->formatStateUsing(fn (?string $state): ?string => $state ? ltrim($state, '+') : null)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state ? '+'.ltrim($state, '+') : null),
                    ]),
                    TranslatableTabs::make('name_translations')
                        ->fields(fn (string $locale, bool $isDefault) => [
                            TextInput::make("name.{$locale}")->label(__('localization::fields.name'))->required($isDefault)->maxLength(100),
                        ])
                        ->tracked(['name']),
                ]),
            Section::make(__('localization::countries.sections.settings'))
                ->columnSpan(['lg' => 1])
                ->schema([
                    Select::make('currency_code')->label(__('localization::countries.currency'))->options(fn () => app(CurrencyProvider::class)->activeOptions())->searchable(),
                    Toggle::make('is_eu')->label(__('localization::countries.is_eu'))->helperText(__('localization::countries.is_eu_hint')),
                    Toggle::make('is_active')->label(__('localization::fields.is_active'))->default(true),
                ]),
            Section::make(__('localization::countries.sections.address_format'))
                ->description(__('localization::countries.address_format_hint'))
                ->columnSpanFull()
                ->collapsible()
                ->collapsed(fn (string $operation): bool => $operation === 'edit')
                ->columns(3)
                ->schema([
                    CheckboxList::make('address_format.fields')->label(__('localization::countries.fields_shown'))->options($fields)->default(self::ADDRESS_FIELDS),
                    CheckboxList::make('address_format.required')->label(__('localization::countries.fields_required'))->options($fields)->default(['line1', 'city', 'postcode']),
                    TextInput::make('address_format.postcode_regex')->label(__('localization::countries.postcode_regex'))
                        ->placeholder('^\d{6}$')
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && @preg_match('/'.str_replace('/', '\/', (string) $value).'/', '') === false) {
                                $fail(__('localization::countries.invalid_regex'));
                            }
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('regions'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('ISO')->badge()->color('gray')->sortable()->searchable(),
                TextColumn::make('name')->label(__('localization::fields.name'))->searchable(query: fn (Builder $query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('currency_code')->label(__('localization::countries.currency'))->placeholder('—'),
                TextColumn::make('phone_code')->label(__('localization::countries.phone_code'))->placeholder('—')->toggleable(),
                TextColumn::make('regions_count')->label(__('localization::countries.regions'))->alignCenter()->toggleable(),
                IconColumn::make('is_eu')->label(__('localization::countries.is_eu'))->boolean()->falseIcon(null)->alignCenter(),
                ToggleColumn::make('is_active')->label(__('localization::fields.is_active')),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('localization::fields.is_active')),
                TernaryFilter::make('is_eu')->label(__('localization::countries.is_eu')),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RegionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCountries::route('/'),
            'edit' => EditCountry::route('/{record}/edit'),
        ];
    }
}
