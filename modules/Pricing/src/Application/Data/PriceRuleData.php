<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

/**
 * Read model of a price rule for the pipeline.
 */
final readonly class PriceRuleData
{
    /**
     * @param  array<string, mixed>  $conditions
     * @param  array<string, mixed>  $action
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $name,
        public ?int $priceListId,
        public array $conditions,
        public array $action,
        public int $priority,
        public bool $stopProcessing,
    ) {}

    public function needsCatalogFacts(): bool
    {
        foreach (['category_ids', 'brand_ids', 'product_ids'] as $key) {
            if (! empty($this->conditions[$key])) {
                return true;
            }
        }

        return false;
    }
}
