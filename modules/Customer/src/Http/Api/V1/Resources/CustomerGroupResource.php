<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customer\Domain\Models\CustomerGroup;

/** @mixin CustomerGroup */
final class CustomerGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'translations' => $this->getTranslations('name'),
            'is_b2b' => $this->is_b2b,
            'is_default' => $this->is_default,
        ];
    }
}
