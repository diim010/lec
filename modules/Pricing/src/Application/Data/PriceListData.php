<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Pricing\Domain\Enums\PriceListType;

/**
 * Read model of a price list for other modules and the calculation pipeline.
 */
final readonly class PriceListData
{
    /**
     * @param  array<string, mixed>  $rounding  conversion.rounding: {strategy, ending|step}
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public PriceListType $type,
        public string $currency,
        public TaxMode $taxMode,
        public ?int $parentId = null,
        public bool $autoConvert = false,
        public ?int $sourcePriceListId = null,
        public string $markupPercent = '0',
        public array $rounding = [],
        public int $priority = 0,
    ) {}
}
