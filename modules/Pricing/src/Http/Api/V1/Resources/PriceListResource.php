<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Infrastructure\PriceListIndex;

/** @mixin PriceList */
final class PriceListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $index = app(PriceListIndex::class);
        $conversion = $this->conversion;

        if (is_array($conversion) && isset($conversion['source_price_list_id'])) {
            $conversion['source_price_list_id'] = $index->reference((int) $conversion['source_price_list_id'])['id'] ?? null;
        }

        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslations('name'),
            'type' => $this->type->value,
            'currency' => $this->currency,
            'tax_mode' => $this->tax_mode->value,
            'parent' => $index->reference($this->parent_id),
            'auto_convert' => $this->auto_convert,
            'conversion' => $conversion,
            'priority' => $this->priority,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_to' => $this->valid_to?->toIso8601String(),
            'is_active' => $this->is_active,
            'assignments' => AssignmentResource::collection($this->whenLoaded('assignments')),
        ];
    }
}
