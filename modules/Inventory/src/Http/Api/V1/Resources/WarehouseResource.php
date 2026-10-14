<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\Domain\Models\Warehouse;

/** @mixin Warehouse */
final class WarehouseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'translations' => $this->getTranslations('name'),
            'address' => $this->toAddress(),
            'country_code' => $this->country_code,
            'timezone' => $this->timezone,
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'channels' => $this->whenLoaded('channelAssignments', fn () => $this->channelAssignments
                ->map(fn ($assignment): array => ['channel_id' => $assignment->channel_id, 'priority' => $assignment->priority])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
