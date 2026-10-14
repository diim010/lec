<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

final readonly class ProductSummaryData
{
    /**
     * @param  array<string, string>  $name
     * @param  list<int>  $categoryIds
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $type,
        public string $status,
        public string $sku,
        public array $name,
        public ?int $brandId,
        public array $categoryIds,
        public ?int $taxClassId,
    ) {}
}
