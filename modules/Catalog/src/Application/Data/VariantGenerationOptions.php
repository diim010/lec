<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

final readonly class VariantGenerationOptions
{
    /**
     * @param  string  $skuTemplate  tokens: {SKU} product sku, {<option_code>} value suffix, {#} running number
     */
    public function __construct(
        public string $skuTemplate = '{SKU}-{values}',
        public bool $activate = true,
        public bool $dryRun = false,
        public bool $deactivateOrphans = false,
    ) {}
}
