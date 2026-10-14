<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\OptionValue;

/** @mixin OptionValue */
final class OptionValueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'label' => $this->getTranslation('label', app()->getLocale()),
            'labels' => $this->when($request->input('locales') === 'all', fn () => $this->getTranslations('label')),
            'swatch' => $this->swatch,
            'price_modifier' => [
                'type' => $this->price_modifier_type->value,
                'percent' => $this->price_modifier_percent === null ? null : rtrim(rtrim((string) $this->price_modifier_percent, '0'), '.'),
                'amounts' => $this->price_modifier_amounts,
            ],
            'weight_modifier_grams' => $this->weight_modifier_grams,
            'sku_suffix' => $this->sku_suffix,
            'sort' => $this->sort,
            'is_active' => $this->is_active,
        ];
    }
}
