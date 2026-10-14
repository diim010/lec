<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\Channel;

/** @mixin Channel */
final class ChannelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'type' => $this->type->value,
            'hostname' => $this->hostname,
            'default_locale' => $this->default_locale,
            'locales' => $this->locales,
            'default_currency' => $this->default_currency,
            'currencies' => $this->currencies,
            'tax_mode' => $this->tax_mode->value,
            'tax_address_basis' => $this->tax_address_basis->value,
            'country_codes' => $this->country_codes,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
        ];
    }
}
