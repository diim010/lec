<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

use Modules\Inventory\Domain\Enums\StockMovementType;

/**
 * Goods coming in (supplier receipt, customer return). Quantity is a positive decimal string.
 */
final readonly class StockReceiptData
{
    public function __construct(
        public int $warehouseId,
        public int $variantId,
        public string $quantity,
        public ?string $referenceType = null,
        public ?int $referenceId = null,
        public ?int $unitCostAmount = null,
        public ?string $unitCostCurrency = null,
        public ?string $reason = null,
        public ?string $idempotencyKey = null,
        public ?int $createdBy = null,
        public StockMovementType $type = StockMovementType::Receipt,
    ) {}
}
