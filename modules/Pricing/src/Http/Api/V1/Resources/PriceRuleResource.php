<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Infrastructure\PriceListIndex;

/** @mixin PriceRule */
final class PriceRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'price_list' => app(PriceListIndex::class)->reference($this->price_list_id),
            'name' => $this->name,
            'conditions' => (object) $this->conditions,
            'action' => (object) $this->action,
            'priority' => $this->priority,
            'stop_processing' => $this->stop_processing,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_to' => $this->valid_to?->toIso8601String(),
            'is_active' => $this->is_active,
        ];
    }
}
