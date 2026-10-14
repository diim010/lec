<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * One explicit price (a tier) of a variant in a list, already restricted to the validity window.
 */
final readonly class PriceRow
{
    public function __construct(
        public int $listId,
        public string $minQuantity,
        public Money $price,
        public ?Money $compareAt = null,
    ) {}
}
