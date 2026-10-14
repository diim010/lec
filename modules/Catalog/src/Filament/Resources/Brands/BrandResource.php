<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Brands;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Filament\Resources\Brands\Pages\ManageBrands;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\TranslatableTabs;

final class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Tag;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('catalog::brands.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::brands.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Brand ? CatalogLookups::translated($record, 'name') : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * Shared by the brand modal and the "create brand" shortcut on the product form.
     *
     * @return list<Component>
     */
    public static function formComponents(): array
    {
        return [
            TranslatableTabs::make('content')
                ->tracked(['name'])
                ->fields(fn (string $locale, bool $isDefault): array => [
                    TextInput::make("name.{$locale}")->label(__('catalog::brands.fields.name'))->required($isDefault)->maxLength(150),
                    Textarea::make("description.{$locale}")->label(__('catalog::brands.fields.description'))->rows(2),
                ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('code')
                    ->label(__('catalog::brands.fields.code'))
                    ->required()
                    ->maxLength(64)
                    ->alphaDash()
                    ->unique('catalog_brands', 'code', ignoreRecord: true)
                    ->helperText(__('catalog::brands.hints.code')),
                Toggle::make('is_active')->label(__('catalog::brands.fields.is_active'))->default(true)->inline(false),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleanData(array $data): array
    {
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = CatalogLookups::filterTranslations((array) $data[$field]);
            }
        }

        return CatalogLookups::withSlugs($data);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('products'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::brands.fields.name'))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])
                        ->orWhere('code', 'ilike', CatalogLookups::contains($search)))),
                TextColumn::make('code')->label(__('catalog::brands.fields.code'))->fontFamily(FontFamily::Mono)->copyable()->color('gray'),
                TextColumn::make('products_count')->label(__('catalog::brands.fields.products'))->badge()->color('gray')->alignCenter()->sortable(),
                IconColumn::make('is_active')->label(__('catalog::brands.fields.is_active'))->boolean()->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl')->mutateDataUsing(fn (array $data): array => self::cleanData($data)),
                DeleteAction::make()->modalDescription(__('catalog::brands.delete_description')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedTag)
            ->emptyStateHeading(__('catalog::brands.empty.heading'))
            ->emptyStateDescription(__('catalog::brands.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageBrands::route('/')];
    }
}
