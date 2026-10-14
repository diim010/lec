<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Contracts;

use Modules\Catalog\Application\Data\AvailabilityData;
use Modules\Core\Domain\Context\CommerceContext;

/**
 * Extension point implemented by Inventory (see ConfigurationPricer).
 */
interface ConfigurationAvailability
{
    public function availability(int $variantId, string $quantity, CommerceContext $context): AvailabilityData;
}
