<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

use Modules\Inventory\Domain\Enums\StockMovementType;

/**
 * Signed correction of on-hand (stock count, damage, found goods). A reason is mandatory.
 */
final readonly class StockAdjustmentData
{
    public function __construct(
        public int $warehouseId,
        public int $variantId,
        public string $quantity,
        public string $reason,
        public ?string $referenceType = null,
        public ?int $referenceId = null,
        public ?string $idempotencyKey = null,
        public ?int $createdBy = null,
        public StockMovementType $type = StockMovementType::Adjustment,
    ) {}
}
