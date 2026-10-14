<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\VariantPlanStatus;

/**
 * One option-value combination considered by the variant generator.
 */
final readonly class PlannedVariant
{
    /**
     * @param  array<string, int>  $valueIds  option code → option value id
     * @param  array<string, string>  $valueCodes  option code → value code
     */
    public function __construct(
        public array $valueIds,
        public array $valueCodes,
        public string $hash,
        public string $label,
        public VariantPlanStatus $status,
        public ?string $reason = null,
        public ?string $sku = null,
        public ?int $variantId = null,
    ) {}

    public function with(VariantPlanStatus $status, ?string $sku = null, ?int $variantId = null): self
    {
        return new self($this->valueIds, $this->valueCodes, $this->hash, $this->label, $status, $this->reason, $sku ?? $this->sku, $variantId ?? $this->variantId);
    }
}
