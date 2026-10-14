<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

use Modules\Inventory\Domain\Enums\ReservationStatus;

final readonly class ReservationData
{
    public function __construct(
        public int $id,
        public int $stockItemId,
        public int $warehouseId,
        public int $variantId,
        public int $lineId,
        public string $quantity,
        public ReservationStatus $status,
    ) {}
}
