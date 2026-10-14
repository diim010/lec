<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

/**
 * Goods leaving a warehouse without a reservation (write-off, manual shipment). Reserved stock is shipped
 * through ReservationService::consume() instead.
 */
final readonly class StockIssueData
{
    public function __construct(
        public int $warehouseId,
        public int $variantId,
        public string $quantity,
        public ?string $referenceType = null,
        public ?int $referenceId = null,
        public ?string $reason = null,
        public ?string $idempotencyKey = null,
        public ?int $createdBy = null,
    ) {}
}
