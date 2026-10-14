<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\Currency;

/** @mixin Currency */
final class CurrencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'names' => $this->when($request->boolean('all_locales'), fn () => $this->getTranslations('name')),
            'symbol' => $this->symbol,
            'decimals' => $this->decimals,
            'rounding_mode' => $this->rounding_mode->value,
            'cash_rounding_step' => $this->cash_rounding_step,
            'is_base' => $this->is_base,
            'is_active' => $this->is_active,
        ];
    }
}
