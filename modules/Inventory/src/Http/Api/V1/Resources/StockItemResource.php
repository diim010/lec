<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\Domain\Models\StockItem;

/** @mixin StockItem */
final class StockItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'warehouse' => ['id' => $this->warehouse->public_id, 'code' => $this->warehouse->code],
            'variant_id' => $this->variant_id,
            'sku' => $this->sku,
            'on_hand' => $this->on_hand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'low_stock_threshold' => $this->low_stock_threshold,
            'reorder_quantity' => $this->reorder_quantity,
            'backorder_policy' => $this->backorder_policy->value,
            'is_low_stock' => $this->isLowStock(),
            'last_movement_at' => $this->last_movement_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
