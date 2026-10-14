<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use Modules\Catalog\Application\Data\OptionPriceModifier;

/**
 * One line to price. `key` identifies the line in the priceMany() result; fixed modifiers carry
 * money in the context currency, percent modifiers apply to the unit price after tiers.
 */
final readonly class PriceRequest
{
    /**
     * @param  list<OptionPriceModifier>  $modifiers
     */
    public function __construct(
        public string $key,
        public int $variantId,
        public string $quantity = '1',
        public array $modifiers = [],
    ) {}
}
