<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Tax\Domain\Contracts\TaxClassDirectory;

/**
 * Validation rules and public-id → internal-id mapping for product writes.
 */
final class ProductPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(?object $record, ?int $ignoreId = null): array
    {
        $required = $record === null ? 'required' : 'sometimes';

        return [
            'type' => [$record === null ? 'required' : 'sometimes', Rule::enum(ProductType::class)],
            'sku' => [$required, 'string', 'max:64', self::uniqueSku($ignoreId)],
            'name' => [$required, 'array', 'min:1'],
            'name.*' => ['nullable', 'string', 'max:255'],
            'slug' => ['sometimes', 'array'],
            'slug.*' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9\p{L}-]+$/u', self::uniqueSlug($ignoreId)],
            'short_description' => ['sometimes', 'array'],
            'description' => ['sometimes', 'array'],
            'brand' => ['nullable', 'string', 'exists:catalog_brands,public_id'],
            'categories' => ['sometimes', 'array'],
            'categories.*' => ['string', 'exists:catalog_categories,public_id'],
            'tax_class' => ['nullable', 'string', 'max:32'],
            'uom' => ['sometimes', 'string', 'max:16', 'exists:loc_units_of_measure,code'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'dimensions_mm' => ['nullable', 'array'],
            'dimensions_mm.l' => ['sometimes', 'integer', 'min:0'],
            'dimensions_mm.w' => ['sometimes', 'integer', 'min:0'],
            'dimensions_mm.h' => ['sometimes', 'integer', 'min:0'],
            'attributes' => ['sometimes', 'array'],
            'is_visible' => ['sometimes', 'boolean'],
            'meta' => ['sometimes', 'array'],
        ];
    }

    /**
     * Slugs are unique per locale among non-deleted products (storefront lookups use them).
     */
    private static function uniqueSlug(?int $ignoreId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
            if (blank($value)) {
                return;
            }

            $locale = substr($attribute, strlen('slug.'));
            $taken = Product::query()
                ->whereRaw('slug->>? = ?', [$locale, (string) $value])
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists();

            if ($taken) {
                $fail(__('catalog::products.errors.slug_taken'));
            }
        };
    }

    /**
     * SKUs are unique case-insensitively among non-deleted products (matches the upper(sku) index).
     */
    private static function uniqueSku(?int $ignoreId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
            $taken = Product::query()
                ->whereRaw('upper(sku) = ?', [mb_strtoupper((string) $value)])
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists();

            if ($taken) {
                $fail(__('catalog::products.errors.sku_taken'));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data  validated payload
     * @return array{0: array<string, mixed>, 1: list<int>|null} [product attributes, category ids]
     */
    public static function map(array $data): array
    {
        $attributes = $data;
        unset($attributes['brand'], $attributes['categories'], $attributes['tax_class'], $attributes['uom']);

        if (array_key_exists('brand', $data)) {
            $attributes['brand_id'] = $data['brand'] === null ? null : Brand::query()->where('public_id', $data['brand'])->value('id');
        }

        if (array_key_exists('uom', $data)) {
            $attributes['uom_code'] = $data['uom'];
        }

        if (array_key_exists('tax_class', $data)) {
            $attributes['tax_class_id'] = self::taxClassId($data['tax_class']);
        }

        $categories = isset($data['categories'])
            ? Category::query()->whereIn('public_id', $data['categories'])->get()->sortBy(fn (Category $c): int => array_search($c->public_id, $data['categories'], true))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()
            : null;

        return [$attributes, $categories];
    }

    private static function taxClassId(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        if (! app()->bound(TaxClassDirectory::class)) {
            return null;
        }

        $class = app(TaxClassDirectory::class)->findByCode($code);

        if ($class === null) {
            throw ValidationException::withMessages(['tax_class' => __('catalog::products.errors.unknown_tax_class', ['code' => $code])]);
        }

        return $class->id;
    }
}
