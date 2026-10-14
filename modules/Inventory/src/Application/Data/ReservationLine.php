<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class ReservationLine
{
    public function __construct(
        public int $lineId,
        public int $variantId,
        public string $quantity,
    ) {}
}
