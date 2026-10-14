<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class WarehouseStockData
{
    public function __construct(
        public int $warehouseId,
        public string $warehouseCode,
        public string $onHand,
        public string $reserved,
        public string $available,
        public bool $backorderable,
        public ?string $lowStockThreshold = null,
    ) {}
}
