<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tax\Domain\Models\TaxRate;

/** @mixin TaxRate */
final class TaxRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslations('name'),
            'zone' => ['id' => $this->zone->public_id, 'code' => $this->zone->code],
            'class' => ['id' => $this->taxClass->public_id, 'code' => $this->taxClass->code],
            'rate' => (string) $this->rate,
            'is_compound' => $this->is_compound,
            'priority' => $this->priority,
            'valid_from' => $this->valid_from->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'external_code' => $this->external_code,
        ];
    }
}
