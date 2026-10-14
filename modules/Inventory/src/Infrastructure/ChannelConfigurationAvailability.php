<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Modules\Catalog\Application\Data\AvailabilityData;
use Modules\Catalog\Domain\Contracts\ConfigurationAvailability;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Inventory\Domain\Contracts\StockAvailability;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Catalog extension point: answers "can this configuration be bought in this quantity right now" from stock.
 */
final class ChannelConfigurationAvailability implements ConfigurationAvailability
{
    public function __construct(private readonly StockAvailability $stock) {}

    public function availability(int $variantId, string $quantity, CommerceContext $context): AvailabilityData
    {
        $stock = $this->stock->forVariant($variantId, $context);
        $requested = Quantity::isValid($quantity) && Quantity::isPositive(Quantity::of($quantity)) ? Quantity::of($quantity) : '1.0000';

        $inStock = $stock->backorderable
            || (Quantity::isPositive($stock->available) && Quantity::compare($stock->available, $requested) >= 0);

        return new AvailabilityData(Quantity::format($stock->available), $inStock, $stock->backorderable);
    }
}
