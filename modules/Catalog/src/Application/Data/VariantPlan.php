<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\VariantPlanStatus;

final readonly class VariantPlan
{
    /**
     * @param  list<PlannedVariant>  $combinations
     * @param  list<int>  $orphanVariantIds  existing variants whose combination is no longer valid
     * @param  list<int>  $createdVariantIds
     */
    public function __construct(
        public array $combinations,
        public array $orphanVariantIds = [],
        public array $createdVariantIds = [],
        public bool $dryRun = true,
    ) {}

    public function count(VariantPlanStatus $status): int
    {
        return count(array_filter($this->combinations, fn (PlannedVariant $c): bool => $c->status === $status));
    }
}
