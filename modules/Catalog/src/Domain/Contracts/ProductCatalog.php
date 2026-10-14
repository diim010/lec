<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Contracts;

use Modules\Catalog\Application\Data\ProductSummaryData;
use Modules\Catalog\Application\Data\VariantData;

/**
 * Public read API of the catalog for Pricing, Inventory, Sales, B2B and Marketing.
 */
interface ProductCatalog
{
    public function findVariant(int $variantId): ?VariantData;

    /**
     * @param  list<int>  $variantIds
     * @return array<int, VariantData> keyed by variant id
     */
    public function findVariants(array $variantIds): array;

    public function findVariantBySku(string $sku): ?VariantData;

    public function findProduct(int $productId): ?ProductSummaryData;

    /**
     * Category ids of a product together with all their ancestors (price rules / promotions by category).
     *
     * @return list<int>
     */
    public function categoryIdsWithAncestors(int $productId): array;

    /**
     * @return list<int>
     */
    public function descendantCategoryIds(int $categoryId): array;
}
