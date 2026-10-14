<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Contracts;

use Modules\Catalog\Application\Data\ConfigurationPrice;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Core\Domain\Context\CommerceContext;

/**
 * Extension point implemented by Pricing. Catalog never depends on Pricing (ADR-0010):
 * when the module is disabled no pricer is bound and prices are simply absent.
 */
interface ConfigurationPricer
{
    /**
     * @param  list<OptionPriceModifier>  $optionModifiers
     */
    public function price(int $variantId, string $quantity, array $optionModifiers, CommerceContext $context): ?ConfigurationPrice;
}
