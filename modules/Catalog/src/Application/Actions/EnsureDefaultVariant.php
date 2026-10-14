<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;
use Modules\Core\Application\Action;

/**
 * Simple and service products own exactly one default variant (the sellable unit); this keeps it in
 * sync with the product SKU. Configurable products and bundles have no default variant.
 */
final class EnsureDefaultVariant extends Action
{
    public function handle(Product $product): ?ProductVariant
    {
        if (! $product->type->hasSingleVariant()) {
            return null;
        }

        $variant = ProductVariant::query()->where('product_id', $product->id)->where('is_default', true)->first();

        if ($variant === null) {
            return ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $product->sku,
                'combination_hash' => CombinationHash::empty(),
                'is_default' => true,
                'is_active' => true,
            ]);
        }

        if ($variant->sku !== $product->sku) {
            $variant->update(['sku' => $product->sku]);
        }

        return $variant;
    }
}
