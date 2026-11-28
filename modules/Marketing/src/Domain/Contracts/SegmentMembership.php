<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Contracts;

/**
 * Public API of the Marketing module: which segments a customer belongs to.
 */
interface SegmentMembership
{
    /**
     * @return list<int> segment ids
     */
    public function segmentsOf(int $customerId): array;
}
