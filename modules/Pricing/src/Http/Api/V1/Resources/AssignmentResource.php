<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Infrastructure\PriceListIndex;

/** @mixin PriceListAssignment */
final class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'price_list_id' => app(PriceListIndex::class)->reference($this->price_list_id)['id'] ?? null,
            'channel_id' => $this->channel_id,
            'customer_group_id' => $this->customer_group_id,
            'customer_id' => $this->customer_id,
            'company_id' => $this->company_id,
            'priority' => $this->priority,
        ];
    }
}
