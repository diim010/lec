<?php

declare(strict_types=1);

namespace Modules\Pricing\Infrastructure;

use Modules\Catalog\Application\Data\ConfigurationPrice;
use Modules\Catalog\Domain\Contracts\ConfigurationPricer;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Domain\Contracts\PriceResolver;

/**
 * Gives Catalog's configurator real prices (ADR-0010). An unpriced variant or a missing exchange
 * rate yields null — the configurator then returns the configuration without a price.
 */
final class PricingConfigurationPricer implements ConfigurationPricer
{
    public function __construct(private readonly PriceResolver $prices) {}

    public function price(int $variantId, string $quantity, array $optionModifiers, CommerceContext $context): ?ConfigurationPrice
    {
        try {
            $result = $this->prices->price(new PriceRequest('configuration', $variantId, $quantity, $optionModifiers), $context);
        } catch (DomainRuleViolation) {
            return null;
        }

        return new ConfigurationPrice($result->unitPrice, $result->compareAtPrice);
    }
}
