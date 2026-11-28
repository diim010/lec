<?php

declare(strict_types=1);

namespace Modules\Marketing\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * A single discount produced by a promotion. `source=promotion` prevents double application.
 */
final readonly class AdjustmentData
{
    public function __construct(
        public string $type,
        public Money $amount,
        public int $promotionId,
        public string $promotionCode,
        public string $source = 'promotion',
        public bool $freeShipping = false,
    ) {}
}
