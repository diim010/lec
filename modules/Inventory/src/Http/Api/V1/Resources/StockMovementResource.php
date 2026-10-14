<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\Domain\Models\StockMovement;

/** @mixin StockMovement */
final class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'type' => $this->type->value,
            'warehouse' => ['id' => $this->warehouse->public_id, 'code' => $this->warehouse->code],
            'variant_id' => $this->variant_id,
            'sku' => $this->stockItem->sku,
            'quantity' => $this->quantity,
            'balance_after' => $this->balance_after,
            'reference' => $this->reference_type === null ? null : ['type' => $this->reference_type, 'id' => $this->reference_id],
            'unit_cost' => $this->unit_cost_amount === null ? null : ['amount' => $this->unit_cost_amount, 'currency' => $this->unit_cost_currency],
            'reason' => $this->reason,
            'created_by' => $this->created_by,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
