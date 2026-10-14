<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;

/**
 * Maps between the product form state and the SaveProduct action payload.
 */
final class ProductFormData
{
    private const TRANSLATABLE = ['name', 'slug', 'short_description', 'description'];

    /**
     * Form state for an existing product: attributes + ordered category ids + options/rules state.
     *
     * @param  array<string, mixed>  $data  Product::attributesToArray()
     * @return array<string, mixed>
     */
    public static function fill(Product $product, array $data): array
    {
        $data['category_ids'] = $product->categories()->orderByPivot('position')->pluck('catalog_categories.id')->map(fn ($id): int => (int) $id)->all();

        if ($product->type->supportsOptions()) {
            $data = [...$data, ...ProductOptionsState::fill($product)];
        }

        return $data;
    }

    /**
     * Splits dehydrated form state into the product attributes, category ids, the requested status
     * and the remaining state owned by other handlers (options, rules).
     *
     * Translations the user blanked out on an existing product are sent as null so the action clears
     * them (spatie only overwrites the locales it receives).
     *
     * @param  array<string, mixed>  $data
     * @return array{attributes: array<string, mixed>, categories: list<int>|null, status: ?ProductStatus, rest: array<string, mixed>}
     */
    public static function split(array $data, ?Product $record = null): array
    {
        $rest = [];
        foreach (['product_options', 'option_rules', 'hidden_rules'] as $key) {
            if (array_key_exists($key, $data)) {
                $rest[$key] = $data[$key];
                unset($data[$key]);
            }
        }

        $categories = null;
        if (array_key_exists('category_ids', $data)) {
            $categories = array_values(array_map('intval', (array) $data['category_ids']));
            unset($data['category_ids']);
        }

        $status = isset($data['status']) ? ProductStatus::tryFrom((string) ($data['status'] instanceof ProductStatus ? $data['status']->value : $data['status'])) : null;
        unset($data['status']);

        foreach (self::TRANSLATABLE as $field) {
            if (array_key_exists($field, $data)) {
                $kept = CatalogLookups::filterTranslations((array) $data[$field]);
                $cleared = $record === null ? [] : array_fill_keys(array_diff(array_keys($record->getTranslations($field)), array_keys($kept)), null);
                $data[$field] = [...$kept, ...$cleared];
            }
        }

        if (isset($data['meta']) && is_array($data['meta'])) {
            foreach (['title', 'description'] as $field) {
                $data['meta'][$field] = CatalogLookups::filterTranslations((array) ($data['meta'][$field] ?? []));
            }
        }

        if (array_key_exists('attributes', $data)) {
            $data['attributes'] = self::cleanAttributes((array) $data['attributes']);
        }

        foreach (['weight_grams', 'tax_class_id', 'brand_id', 'attribute_set_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = blank($data[$field]) ? null : (int) $data[$field];
            }
        }

        return ['attributes' => $data, 'categories' => $categories, 'status' => $status, 'rest' => $rest];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function cleanAttributes(array $attributes): array
    {
        $clean = [];

        foreach ($attributes as $code => $value) {
            if (is_array($value)) {
                $value = array_filter($value, fn (mixed $v): bool => $v !== null && $v !== '');
            }

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $clean[$code] = $value;
        }

        return $clean;
    }
}
