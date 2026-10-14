<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionValueDefinition;
use Modules\Catalog\Application\Data\RuleDefinition;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\OptionRule;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductOption;
use Modules\Catalog\Domain\Models\ProductOptionValue;

/**
 * Turns a product's option graph (library options, allowed values, overrides, rules) into immutable
 * definitions used by the rule engine, planner and resolver. Four queries, no lazy loading.
 */
final class ProductOptionLoader
{
    /**
     * @return list<OptionDefinition>
     */
    public function options(Product $product): array
    {
        $product->loadMissing(['productOptions.option.values', 'productOptions.allowedValues.optionValue']);

        $definitions = [];
        foreach ($product->productOptions as $productOption) {
            $option = $productOption->option;
            if (! $option->is_active) {
                continue;
            }

            $definitions[] = new OptionDefinition(
                optionId: $option->id,
                code: $option->code,
                name: $option->getTranslations('name'),
                type: $option->type,
                isRequired: $productOption->is_required,
                affectsVariant: $productOption->affects_variant && $option->type->hasValues(),
                config: $option->config,
                values: $this->values($productOption),
            );
        }

        return $definitions;
    }

    /**
     * @return list<RuleDefinition>
     */
    public function rules(Product $product): array
    {
        $product->loadMissing('optionRules');

        return $product->optionRules
            ->filter(fn (OptionRule $rule): bool => $rule->is_active && isset($rule->target['option']))
            ->map(fn (OptionRule $rule): RuleDefinition => new RuleDefinition(
                id: $rule->id,
                type: $rule->type,
                condition: $rule->condition,
                targetOption: (string) $rule->target['option'],
                targetValues: isset($rule->target['values']) ? array_map('strval', $rule->target['values']) : null,
                message: array_filter($rule->getTranslations('message')),
                priority: $rule->priority,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<OptionValueDefinition>
     */
    private function values(ProductOption $productOption): array
    {
        $option = $productOption->option;

        if ($productOption->allowedValues->isNotEmpty()) {
            return $productOption->allowedValues
                ->filter(fn (ProductOptionValue $pov): bool => $pov->optionValue->is_active)
                ->map(fn (ProductOptionValue $pov): OptionValueDefinition => $this->definition($pov->optionValue, $pov))
                ->values()
                ->all();
        }

        return $option->values
            ->filter(fn (OptionValue $v): bool => $v->is_active)
            ->map(fn (OptionValue $v): OptionValueDefinition => $this->definition($v, null))
            ->values()
            ->all();
    }

    private function definition(OptionValue $value, ?ProductOptionValue $override): OptionValueDefinition
    {
        $overridden = $override?->price_modifier_type !== null;
        $type = $overridden ? $override->price_modifier_type : $value->price_modifier_type;
        $percent = $overridden ? $override->price_modifier_percent : $value->price_modifier_percent;
        $amounts = $overridden ? $override->price_modifier_amounts : $value->price_modifier_amounts;

        return new OptionValueDefinition(
            id: $value->id,
            code: $value->code,
            label: $value->getTranslations('label'),
            swatch: $value->swatch,
            priceType: $type ?? PriceModifierType::None,
            pricePercent: $percent === null ? null : rtrim(rtrim((string) $percent, '0'), '.'),
            priceAmounts: array_map('strval', $amounts ?? []),
            weightGrams: $value->weight_modifier_grams,
            skuSuffix: $value->sku_suffix,
            isDefault: (bool) ($override?->is_default),
        );
    }
}
