<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

/**
 * Read model of a sellable variant for other modules (Pricing, Inventory, Sales).
 */
final readonly class VariantData
{
    /**
     * @param  array<string, string>  $name  locale => text (explicit variant name or product name)
     * @param  list<int>  $optionValueIds
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $productId,
        public string $productPublicId,
        public string $sku,
        public array $name,
        public string $productType,
        public ?int $taxClassId,
        public string $uomCode,
        public ?int $weightGrams,
        public bool $isActive,
        public bool $isSellable,
        public array $optionValueIds,
    ) {}
}
