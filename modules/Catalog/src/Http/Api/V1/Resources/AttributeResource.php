<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeOption;

/** @mixin Attribute */
final class AttributeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'type' => $this->type->value,
            'unit' => $this->unit_code,
            'is_filterable' => $this->is_filterable,
            'is_searchable' => $this->is_searchable,
            'is_comparable' => $this->is_comparable,
            'is_visible_on_storefront' => $this->is_visible_on_storefront,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn (AttributeOption $o): array => [
                'code' => $o->code,
                'label' => $o->getTranslation('label', app()->getLocale()),
                'swatch' => $o->swatch,
            ])),
        ];
    }
}
