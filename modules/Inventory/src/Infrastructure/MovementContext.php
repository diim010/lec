<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

/**
 * Descriptive fields of a movement row, separate from the quantity maths.
 */
final readonly class MovementContext
{
    public function __construct(
        public ?string $referenceType = null,
        public ?int $referenceId = null,
        public ?int $unitCostAmount = null,
        public ?string $unitCostCurrency = null,
        public ?string $reason = null,
        public ?string $idempotencyKey = null,
        public ?int $createdBy = null,
    ) {}
}
