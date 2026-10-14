<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Contracts;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Inventory\Application\Data\FulfilmentCheck;
use Modules\Inventory\Application\Data\StockAvailabilityData;

interface StockAvailability
{
    public function forVariant(int $variantId, CommerceContext $context): StockAvailabilityData;

    /**
     * @param  list<int>  $variantIds
     * @return array<int, StockAvailabilityData> keyed by variant id
     */
    public function forVariants(array $variantIds, CommerceContext $context): array;

    /**
     * Synchronous pre-check before an order is placed (no reservation is made).
     *
     * @param  array<int, string>  $quantities  variant id => quantity
     */
    public function canFulfil(array $quantities, CommerceContext $context): FulfilmentCheck;
}
