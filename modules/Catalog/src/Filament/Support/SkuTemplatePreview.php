<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Illuminate\Support\Str;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\PlannedVariant;
use Modules\Catalog\Domain\Models\Product;

/**
 * Approximate SKU for a not yet created variant, built the way GenerateVariants expands its
 * template ({SKU}, {values}, {#}, {<option_code>}). The real SKU may get a numeric suffix when taken.
 */
final class SkuTemplatePreview
{
    /**
     * @param  list<OptionDefinition>  $variantOptions
     */
    public static function render(Product $product, PlannedVariant $combination, array $variantOptions, string $template, int $number): string
    {
        $suffixes = [];
        $replace = ['{SKU}' => $product->sku, '{#}' => (string) $number];

        foreach ($variantOptions as $option) {
            $value = $option->value($combination->valueCodes[$option->code] ?? '');
            $suffix = ltrim((string) ($value?->skuSuffix ?: Str::upper(Str::slug((string) $value?->code, ''))), '-');
            $suffixes[] = $suffix;
            $replace['{'.$option->code.'}'] = $suffix;
        }
        $replace['{values}'] = implode('-', $suffixes);

        return Str::limit(trim(strtr($template, $replace), '-'), 60, '');
    }
}
