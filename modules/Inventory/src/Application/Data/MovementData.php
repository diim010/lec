<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\StockMovementType;

final readonly class MovementData
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $stockItemId,
        public int $warehouseId,
        public int $variantId,
        public StockMovementType $type,
        public string $quantity,
        public string $balanceAfter,
        public ?string $referenceType,
        public ?int $referenceId,
        public ?string $reason,
        public DateTimeImmutable $occurredAt,
    ) {}
}
