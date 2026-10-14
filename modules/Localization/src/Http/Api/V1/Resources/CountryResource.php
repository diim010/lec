<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Domain\Models\Region;

/** @mixin Country */
final class CountryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'iso3' => $this->iso3,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'phone_code' => $this->phone_code,
            'currency' => $this->currency_code,
            'is_eu' => $this->is_eu,
            'address_format' => $this->address_format,
            'is_active' => $this->is_active,
            'regions' => $this->whenLoaded('regions', fn () => $this->regions->map(fn (Region $r): array => [
                'code' => $r->code,
                'name' => $r->getTranslation('name', app()->getLocale()),
            ])),
        ];
    }
}
