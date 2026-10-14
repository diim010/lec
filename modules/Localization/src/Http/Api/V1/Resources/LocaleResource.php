<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\Locale;

/** @mixin Locale */
final class LocaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->name,
            'native_name' => $this->native_name,
            'fallback' => $this->fallback_code,
            'is_rtl' => $this->is_rtl,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
        ];
    }
}
