<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

/**
 * What price rules need to know about a variant's product.
 */
final readonly class VariantFacts
{
    /**
     * @param  list<int>  $categoryIds  direct categories and all their ancestors
     */
    public function __construct(
        public int $variantId,
        public int $productId,
        public ?int $brandId,
        public array $categoryIds,
    ) {}
}
