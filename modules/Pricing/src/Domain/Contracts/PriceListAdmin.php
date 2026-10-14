<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Contracts;

use Modules\Pricing\Application\Data\AssignmentScope;

interface PriceListAdmin
{
    /**
     * Idempotent: assigning the same list to the same scope again only updates the priority.
     */
    public function assign(int $priceListId, AssignmentScope $scope, int $priority = 0): void;

    public function unassign(int $priceListId, AssignmentScope $scope): void;
}
