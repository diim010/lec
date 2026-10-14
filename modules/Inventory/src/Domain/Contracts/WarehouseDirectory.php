<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Contracts;

use Modules\Inventory\Application\Data\WarehouseData;

interface WarehouseDirectory
{
    public function find(int $warehouseId): ?WarehouseData;

    /**
     * Active warehouses that may serve the channel, best first (channel priority, then warehouse priority).
     * A channel without any assignment is served by every active warehouse.
     *
     * @return list<WarehouseData>
     */
    public function forChannel(?int $channelId): array;
}
