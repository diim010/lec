<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\UnitOfMeasure;

/** @mixin UnitOfMeasure */
final class UnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'symbol' => $this->getTranslation('symbol', app()->getLocale()),
            'dimension' => $this->dimension->value,
            'base_unit' => $this->whenLoaded('baseUnit', fn () => $this->baseUnit?->code),
            'factor' => rtrim(rtrim((string) $this->factor, '0'), '.'),
            'precision' => $this->precision,
        ];
    }
}
