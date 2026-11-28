<?php

declare(strict_types=1);

namespace Modules\Marketing\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * Fixture-friendly cart line used by the promotion engine before Sales exists.
 * `Sales\CartSnapshot` will map to this DTO in P2.
 */
final readonly class CartLineData
{
    /**
     * @param  list<int>  $categoryIds
     */
    public function __construct(
        public int $variantId,
        public int $productId,
        public array $categoryIds,
        public string $quantity,
        public Money $unitPrice,
        public Money $lineTotal,
    ) {}
}
