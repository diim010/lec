<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tax\Domain\Models\TaxClass;

/** @mixin TaxClass */
final class TaxClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslations('name'),
            'kind' => $this->kind->value,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
        ];
    }
}
