<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Application\Data\ProductSummaryData;
use Modules\Catalog\Application\Data\VariantData;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;

final class EloquentProductCatalog implements ProductCatalog
{
    public function findVariant(int $variantId): ?VariantData
    {
        return $this->findVariants([$variantId])[$variantId] ?? null;
    }

    public function findVariants(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        return $this->variants(ProductVariant::query()->whereKey($variantIds));
    }

    public function findVariantBySku(string $sku): ?VariantData
    {
        $variants = $this->variants(ProductVariant::query()->whereRaw('upper(sku) = ?', [mb_strtoupper($sku)]));

        return $variants === [] ? null : reset($variants);
    }

    public function findProduct(int $productId): ?ProductSummaryData
    {
        $product = Product::query()->with('categories:id')->find($productId);

        return $product === null ? null : new ProductSummaryData(
            id: $product->id,
            publicId: $product->public_id,
            type: $product->type->value,
            status: $product->status->value,
            sku: $product->sku,
            name: $product->getTranslations('name'),
            brandId: $product->brand_id,
            categoryIds: $product->categories->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            taxClassId: $product->tax_class_id,
        );
    }

    public function categoryIdsWithAncestors(int $productId): array
    {
        $paths = Category::query()
            ->whereIn('id', Product::query()->whereKey($productId)->first()?->categories()->pluck('catalog_categories.id') ?? [])
            ->pluck('path');

        $ids = [];
        foreach ($paths as $path) {
            foreach (array_filter(explode('/', (string) $path)) as $id) {
                $ids[(int) $id] = true;
            }
        }

        return array_keys($ids);
    }

    public function descendantCategoryIds(int $categoryId): array
    {
        $path = Category::query()->whereKey($categoryId)->value('path');

        return $path === null ? [] : Category::query()->where('path', 'like', $path.'%')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @param  Builder<ProductVariant>  $query
     * @return array<int, VariantData>
     */
    private function variants($query): array
    {
        $result = [];

        foreach ($query->with(['product', 'optionValues:id'])->get() as $variant) {
            $product = $variant->product;
            $names = $variant->getTranslations('name') ?: $product->getTranslations('name');

            $result[$variant->id] = new VariantData(
                id: $variant->id,
                publicId: $variant->public_id,
                productId: $product->id,
                productPublicId: $product->public_id,
                sku: $variant->sku,
                name: array_filter($names),
                productType: $product->type->value,
                taxClassId: $product->tax_class_id,
                uomCode: $product->uom_code,
                weightGrams: $variant->weight_grams ?? $product->weight_grams,
                isActive: $variant->is_active,
                isSellable: $variant->is_active && $product->status === ProductStatus::Active,
                optionValueIds: $variant->optionValues->map(fn (OptionValue $v): int => $v->id)->all(),
            );
        }

        return $result;
    }
}
