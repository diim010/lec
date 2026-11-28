<?php

declare(strict_types=1);

namespace Modules\Marketing\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * Deterministic result of the promotion engine: adjustments + human-readable breakdown.
 */
final readonly class PromotionEvaluationData
{
    /**
     * @param  list<AdjustmentData>  $adjustments
     * @param  list<int>  $appliedPromotionIds
     * @param  list<string>  $breakdown
     */
    public function __construct(
        public array $adjustments,
        public array $appliedPromotionIds,
        public array $breakdown,
        public Money $discountTotal,
        public bool $isDryRun = false,
    ) {}
}
