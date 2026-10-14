<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\Actions\SyncProductOptions;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Http\Api\V1\Resources\ProductResource;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * GET/PUT /admin/products/{product}/options — the full set of options of a product (PUT replaces it).
 */
final class ProductOptionsController
{
    public function show(string $product): ProductResource
    {
        $model = $this->product($product);
        Gate::authorize('view', $model);

        return new ProductResource($model->load('productOptions.option.values', 'productOptions.allowedValues.optionValue'));
    }

    public function replace(Request $request, string $product): ProductResource
    {
        $model = $this->product($product);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'options' => ['present', 'array'],
            'options.*.option' => ['required', 'string', 'exists:catalog_options,code'],
            'options.*.required' => ['sometimes', 'boolean'],
            'options.*.affects_variant' => ['sometimes', 'boolean'],
            'options.*.values' => ['sometimes', 'array'],
            'options.*.values.*.value' => ['required', 'string'],
            'options.*.values.*.is_default' => ['sometimes', 'boolean'],
            'options.*.values.*.price_modifier_type' => ['nullable', Rule::enum(PriceModifierType::class)],
            'options.*.values.*.price_modifier_percent' => ['nullable', 'numeric'],
            'options.*.values.*.price_modifier_amounts' => ['nullable', 'array'],
        ]);

        $rows = [];
        foreach ($data['options'] as $row) {
            $option = Option::query()->where('code', $row['option'])->with('values')->firstOrFail();
            $values = [];

            foreach ($row['values'] ?? [] as $v) {
                $value = $option->values->firstWhere('code', $v['value'])
                    ?? throw new DomainRuleViolation(__('catalog::errors.value_not_in_option', ['option' => $option->code]), 'option_value_mismatch');

                $values[] = [
                    'option_value_id' => $value->id,
                    'is_default' => $v['is_default'] ?? false,
                    'price_modifier_type' => $v['price_modifier_type'] ?? null,
                    'price_modifier_percent' => $v['price_modifier_percent'] ?? null,
                    'price_modifier_amounts' => $v['price_modifier_amounts'] ?? null,
                ];
            }

            $rows[] = ['option_id' => $option->id, 'is_required' => $row['required'] ?? true, 'affects_variant' => $row['affects_variant'] ?? true, 'values' => $values];
        }

        SyncProductOptions::make()->handle($model, $rows);

        return new ProductResource($model->refresh()->load('productOptions.option.values', 'productOptions.allowedValues.optionValue'));
    }

    private function product(string $publicId): Product
    {
        return Product::query()->where('public_id', $publicId)->firstOrFail();
    }
}
