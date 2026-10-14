<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Contracts;

use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Application\Data\ResolvedConfiguration;
use Modules\Core\Domain\Context\CommerceContext;

interface ConfigurationResolver
{
    /**
     * Validates a selection against the product's options and rules, finds the variant and (when
     * Pricing/Inventory are enabled) the price and availability. Selection problems are returned
     * in the result, never thrown; only an unknown product raises.
     */
    public function resolve(int $productId, ConfigurationInput $input, CommerceContext $context): ResolvedConfiguration;
}
