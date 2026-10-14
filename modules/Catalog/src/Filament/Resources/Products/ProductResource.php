<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products;

use BackedEnum;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\Pages\CreateProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\ListProducts;
use Modules\Catalog\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use Modules\Catalog\Filament\Resources\Products\Schemas\ProductForm;
use Modules\Catalog\Filament\Resources\Products\Tables\ProductsTable;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Clusters\CatalogCluster;

final class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Cube;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'sku';

    public static function getModelLabel(): string
    {
        return __('catalog::products_ui.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::products_ui.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Product ? (CatalogLookups::translated($record, 'name') ?: $record->sku) : '';
    }

    public static function getRelations(): array
    {
        return [VariantsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }

    /**
     * Name lives in a JSONB translation column, so the default attribute search does not apply.
     *
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $needle = CatalogLookups::contains($search);

        return Product::query()
            ->where(function (Builder $query) use ($needle): void {
                $query->where('sku', 'ilike', $needle)
                    ->orWhereRaw('name::text ilike ?', [$needle])
                    ->orWhereHas('variants', fn (Builder $variants) => $variants->where('sku', 'ilike', $needle));
            })
            ->limit(self::getGlobalSearchResultsLimit())
            ->get()
            ->map(fn (Product $product): GlobalSearchResult => new GlobalSearchResult(
                title: self::getRecordTitle($product),
                url: self::getUrl('edit', ['record' => $product]),
                details: [
                    __('catalog::products_ui.fields.sku') => $product->sku,
                    __('catalog::products_ui.fields.type') => $product->type->getLabel(),
                    __('catalog::products_ui.fields.status') => $product->status->getLabel(),
                ],
            ));
    }
}
