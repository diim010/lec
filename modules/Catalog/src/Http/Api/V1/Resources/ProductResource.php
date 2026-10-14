<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductOption;
use Modules\Catalog\Domain\Models\ProductOptionValue;
use Modules\Catalog\Infrastructure\PublicAttributeCodes;

/**
 * One shape for admin and storefront; admin-only fields (status, audit, lock version) are
 * included when the request is an admin route.
 *
 * @mixin Product
 */
final class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $admin = $request->routeIs('api.v1.admin.*');

        return [
            'id' => $this->public_id,
            'type' => $this->type->value,
            'sku' => $this->sku,
            'name' => $this->getTranslation('name', $locale),
            'slug' => $this->getTranslation('slug', $locale, true),
            'short_description' => $this->getTranslation('short_description', $locale, true),
            'description' => $this->getTranslation('description', $locale, true),
            'uom' => $this->uom_code,
            'weight_grams' => $this->weight_grams,
            'dimensions_mm' => $this->dimensions_mm,
            'attributes' => (object) $this->visibleAttributes($admin),
            'published_at' => $this->published_at?->toIso8601String(),
            $this->mergeWhen($admin, fn (): array => [
                'status' => $this->status->value,
                'is_visible' => $this->is_visible,
                'tax_class_id' => $this->tax_class_id,
                'names' => $this->getTranslations('name'),
                'slugs' => $this->getTranslations('slug'),
                'descriptions' => $this->getTranslations('description'),
                'meta' => (object) $this->meta,
                'version' => $this->lock_version,
                'updated_at' => $this->updated_at?->toIso8601String(),
            ]),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand === null ? null : BrandResource::make($this->brand)),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (Category $c): array => [
                'id' => $c->public_id,
                'name' => $c->getTranslation('name', $locale),
                'is_primary' => (bool) $c->getRelation('pivot')->is_primary,
            ])),
            'variants' => VariantResource::collection($this->whenLoaded('variants')),
            'variants_count' => $this->whenCounted('variants'),
            'options' => $this->whenLoaded('productOptions', fn () => $this->productOptions->map(fn (ProductOption $po): array => [
                'code' => $po->option->code,
                'name' => $po->option->getTranslation('name', $locale),
                'type' => $po->option->type->value,
                'config' => (object) $po->option->config,
                'required' => $po->is_required,
                'affects_variant' => $po->affects_variant,
                'values' => $po->option->type->hasValues()
                    ? ($po->allowedValues->isNotEmpty()
                        ? $po->allowedValues->map(fn (ProductOptionValue $pov): array => $this->value($pov->optionValue, $locale))
                        : $po->option->values->map(fn ($v): array => $this->value($v, $locale)))->values()
                    : null,
            ])),
            'rules' => $this->whenLoaded('optionRules', fn () => RuleResource::collection($this->optionRules)),
        ];
    }

    /**
     * Storefront callers only see attributes flagged is_visible_on_storefront; the back office sees all.
     *
     * @return array<string, mixed>
     */
    private function visibleAttributes(bool $admin): array
    {
        $all = (array) $this->resource->getAttribute('attributes');

        if ($admin) {
            return $all;
        }

        $public = app(PublicAttributeCodes::class)->all();

        return array_intersect_key($all, array_flip($public));
    }

    /**
     * @return array<string, mixed>
     */
    private function value(OptionValue $value, string $locale): array
    {
        return [
            'code' => $value->code,
            'label' => $value->getTranslation('label', $locale),
            'swatch' => $value->swatch,
            'price_modifier_type' => $value->price_modifier_type->value,
        ];
    }
}
