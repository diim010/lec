<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\ProductVariant;

/** @mixin ProductVariant */
final class VariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->when($this->relationLoaded('optionValues'), fn (): string => $this->displayName()),
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'weight_grams' => $this->weight_grams,
            'position' => $this->position,
            'options' => $this->whenLoaded('optionValues', fn () => $this->optionValues->mapWithKeys(fn (OptionValue $v): array => [
                $v->getRelation('pivot')->option_id => ['value' => $v->code, 'label' => $v->getTranslation('label', app()->getLocale())],
            ])->values()),
            'product_id' => $this->whenLoaded('product', fn () => $this->product->public_id),
        ];
    }
}
