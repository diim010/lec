<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Attributes;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Domain\Enums\AttributeType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Filament\Resources\Attributes\Pages\ManageAttributes;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\TranslatableTabs;

final class AttributeResource extends Resource
{
    protected static ?string $model = Attribute::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ListBullet;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('catalog::ui.groups.characteristics');
    }

    public static function getModelLabel(): string
    {
        return __('catalog::attributes.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::attributes.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Attribute ? CatalogLookups::translated($record, 'name') : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * @return list<Component>
     */
    public static function formComponents(): array
    {
        $isChoice = fn (Get $get): bool => AttributeType::tryFrom((string) CatalogLookups::scalar($get('type')))?->hasOptions() ?? false;
        $locales = CatalogLookups::locales();

        return [
            TranslatableTabs::make('content')
                ->tracked(['name'])
                ->fields(fn (string $locale, bool $isDefault): array => [
                    TextInput::make("name.{$locale}")->label(__('catalog::attributes.fields.name'))->required($isDefault)->maxLength(150),
                ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('code')
                    ->label(__('catalog::attributes.fields.code'))
                    ->required()
                    ->maxLength(64)
                    ->alphaDash()
                    ->unique('catalog_attributes', 'code', ignoreRecord: true)
                    ->disabledOn('edit')
                    ->helperText(__('catalog::attributes.hints.code')),
                TextInput::make('unit_code')
                    ->label(__('catalog::attributes.fields.unit'))
                    ->maxLength(16)
                    ->visible(fn (Get $get): bool => CatalogLookups::scalar($get('type')) === AttributeType::Number->value),
            ]),
            ToggleButtons::make('type')
                ->label(__('catalog::attributes.fields.type'))
                ->options(AttributeType::class)
                ->default(AttributeType::Text->value)
                ->inline()
                ->required()
                ->live(),
            Grid::make(['default' => 2, 'md' => 4])->schema([
                Toggle::make('is_translatable')
                    ->label(__('catalog::attributes.fields.is_translatable'))
                    ->inline(false)
                    ->visible(fn (Get $get): bool => in_array(CatalogLookups::scalar($get('type')), [AttributeType::Text->value, AttributeType::Textarea->value], true)),
                Toggle::make('is_filterable')->label(__('catalog::attributes.fields.is_filterable'))->inline(false),
                Toggle::make('is_visible_on_storefront')->label(__('catalog::attributes.fields.is_visible_on_storefront'))->helperText(__('catalog::attributes.hints.visible_on_storefront'))->inline(false),
                Toggle::make('is_searchable')->label(__('catalog::attributes.fields.is_searchable'))->inline(false),
                Toggle::make('is_comparable')->label(__('catalog::attributes.fields.is_comparable'))->inline(false),
            ]),
            Repeater::make('options')
                ->label(__('catalog::attributes.fields.options'))
                ->relationship('options')
                ->orderColumn('sort')
                ->reorderableWithButtons()
                ->addActionLabel(__('catalog::attributes.options.add'))
                ->defaultItems(0)
                ->visible($isChoice)
                ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => [...$data, 'label' => CatalogLookups::filterTranslations((array) ($data['label'] ?? []))])
                ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => [...$data, 'label' => CatalogLookups::filterTranslations((array) ($data['label'] ?? []))])
                ->table([
                    TableColumn::make(__('catalog::attributes.options.code'))->width('10rem'),
                    ...array_map(fn (string $locale): TableColumn => TableColumn::make(__('catalog::attributes.options.label', ['locale' => strtoupper($locale)])), $locales),
                    TableColumn::make(__('catalog::attributes.options.swatch'))->width('6rem'),
                ])
                ->schema([
                    TextInput::make('code')->required()->maxLength(64)->alphaDash(),
                    ...array_map(
                        fn (string $locale): TextInput => TextInput::make("label.{$locale}")->required($locale === CatalogLookups::defaultLocale())->maxLength(150),
                        $locales,
                    ),
                    ColorPicker::make('swatch'),
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleanData(array $data): array
    {
        if (array_key_exists('name', $data)) {
            $data['name'] = CatalogLookups::filterTranslations((array) $data['name']);
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('options'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::attributes.fields.name'))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])
                        ->orWhere('code', 'ilike', CatalogLookups::contains($search)))),
                TextColumn::make('code')->label(__('catalog::attributes.fields.code'))->fontFamily(FontFamily::Mono)->copyable()->color('gray'),
                TextColumn::make('type')->label(__('catalog::attributes.fields.type'))->badge()->color('gray'),
                TextColumn::make('options_count')->label(__('catalog::attributes.fields.options_count'))->badge()->color('gray')->alignCenter(),
                IconColumn::make('is_filterable')->label(__('catalog::attributes.fields.is_filterable'))->boolean()->alignCenter()->toggleable(),
                IconColumn::make('is_searchable')->label(__('catalog::attributes.fields.is_searchable'))->boolean()->alignCenter()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_comparable')->label(__('catalog::attributes.fields.is_comparable'))->boolean()->alignCenter()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('type')->label(__('catalog::attributes.fields.type'))->options(CatalogLookups::enumOptions(AttributeType::class))->multiple()])
            ->recordActions([
                EditAction::make()->modalWidth('4xl')->mutateDataUsing(fn (array $data): array => self::cleanData($data)),
                DeleteAction::make()->modalDescription(__('catalog::attributes.delete_description')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedListBullet)
            ->emptyStateHeading(__('catalog::attributes.empty.heading'))
            ->emptyStateDescription(__('catalog::attributes.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageAttributes::route('/')];
    }
}
