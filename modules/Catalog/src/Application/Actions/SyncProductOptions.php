<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductOption;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Replaces the set of options attached to a product (and the allowed value subset per option).
 * Existing variants are not touched: re-run GenerateVariants afterwards and review orphans.
 */
final class SyncProductOptions extends Action
{
    /**
     * @param  list<array{option_id: int, is_required?: bool, affects_variant?: bool, values?: list<array{option_value_id: int, is_default?: bool, price_modifier_type?: string|null, price_modifier_percent?: string|null, price_modifier_amounts?: array<string, string>|null}>}>  $options
     */
    public function handle(Product $product, array $options): Product
    {
        if (! $product->type->supportsOptions()) {
            throw new DomainRuleViolation(__('catalog::errors.options_not_supported', ['type' => $product->type->value]), 'product_options_unsupported');
        }

        return DB::transaction(function () use ($product, $options): Product {
            $keep = [];

            foreach (array_values($options) as $position => $row) {
                $option = Option::query()->findOrFail($row['option_id']);
                $productOption = ProductOption::query()->updateOrCreate(
                    ['product_id' => $product->id, 'option_id' => $option->id],
                    [
                        'is_required' => $row['is_required'] ?? true,
                        'affects_variant' => ($row['affects_variant'] ?? true) && $option->type->hasValues(),
                        'position' => $position,
                    ],
                );
                $keep[] = $productOption->id;

                $this->syncValues($productOption, $option, $row['values'] ?? []);
            }

            ProductOption::query()->where('product_id', $product->id)->whereNotIn('id', $keep)->delete();

            return $product->refresh();
        });
    }

    /**
     * @param  list<array<string, mixed>>  $values
     */
    private function syncValues(ProductOption $productOption, Option $option, array $values): void
    {
        $valid = OptionValue::query()->where('option_id', $option->id)->pluck('id')->all();
        $keep = [];

        foreach (array_values($values) as $position => $row) {
            if (! in_array((int) $row['option_value_id'], $valid, true)) {
                throw new DomainRuleViolation(__('catalog::errors.value_not_in_option', ['option' => $option->code]), 'option_value_mismatch');
            }

            $keep[] = $productOption->allowedValues()->updateOrCreate(
                ['option_value_id' => $row['option_value_id']],
                [
                    'is_default' => $row['is_default'] ?? false,
                    'price_modifier_type' => $row['price_modifier_type'] ?? null,
                    'price_modifier_percent' => $row['price_modifier_percent'] ?? null,
                    'price_modifier_amounts' => $row['price_modifier_amounts'] ?? null,
                    'position' => $position,
                ],
            )->id;
        }

        $productOption->allowedValues()->whereNotIn('id', $keep)->delete();
    }
}
