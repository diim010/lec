<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

/**
 * Assignments are a facet of a price list: whoever may edit price lists manages them.
 */
final class PriceListAssignmentPolicy extends ResourcePolicy
{
    protected string $prefix = 'pricing.price_lists';
}
