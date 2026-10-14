<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Domain\Models\TaxZoneMember;

/** @mixin TaxZone */
final class TaxZoneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslations('name'),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn (TaxZoneMember $m): array => [
                'country_code' => $m->country_code,
                'region_code' => $m->region_code,
                'postcode_pattern' => $m->postcode_pattern,
            ])->values()),
        ];
    }
}
