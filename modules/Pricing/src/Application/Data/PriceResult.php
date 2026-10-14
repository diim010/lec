<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Enums\TaxMode;

/**
 * `unitPrice` is what the customer pays per unit; `originalUnitPrice` the same before price rules
 * (tiers and option modifiers included). `converted` marks an auto-converted price: `rate` is the
 * snapshot to store on documents (ADR-0004).
 */
final readonly class PriceResult implements JsonSerializable
{
    /**
     * @param  list<AppliedPriceRule>  $appliedRules
     * @param  list<array{stage: string, unit: ?string, note: ?string}>  $trace  filled only when tracing is requested
     */
    public function __construct(
        public Money $unitPrice,
        public Money $originalUnitPrice,
        public ?Money $compareAtPrice,
        public TaxMode $taxMode,
        public int $priceListId,
        public array $appliedRules = [],
        public bool $converted = false,
        public ?ExchangeRateSnapshot $rate = null,
        public array $trace = [],
        public string $priceListPublicId = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'unit_price' => $this->unitPrice,
            'original_unit_price' => $this->originalUnitPrice,
            'compare_at_price' => $this->compareAtPrice,
            'tax_mode' => $this->taxMode->value,
            'price_list_id' => $this->priceListPublicId,
            'applied_rules' => $this->appliedRules,
            'converted' => $this->converted,
            'rate' => $this->rate,
            ...($this->trace === [] ? [] : ['trace' => $this->trace]),
        ];
    }
}
