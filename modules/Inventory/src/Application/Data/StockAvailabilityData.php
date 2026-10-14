<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

/**
 * Sellable stock of a variant across the warehouses a channel may use. `available` is never negative:
 * oversold (backorder) warehouses count as zero.
 */
final readonly class StockAvailabilityData
{
    /**
     * @param  list<WarehouseStockData>  $perWarehouse
     */
    public function __construct(
        public int $variantId,
        public string $available,
        public string $onHand,
        public string $reserved,
        public bool $backorderable,
        public array $perWarehouse = [],
    ) {}
}
