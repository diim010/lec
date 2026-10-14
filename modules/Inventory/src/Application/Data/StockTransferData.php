<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class StockTransferData
{
    public function __construct(
        public int $fromWarehouseId,
        public int $toWarehouseId,
        public int $variantId,
        public string $quantity,
        public ?string $reason = null,
        public ?string $idempotencyKey = null,
        public ?int $createdBy = null,
    ) {}
}
