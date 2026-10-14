<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\Data\WarehouseData;
use Modules\Inventory\Domain\Contracts\WarehouseDirectory;
use Modules\Inventory\Domain\Models\Warehouse;

final class EloquentWarehouseDirectory implements WarehouseDirectory
{
    public function find(int $warehouseId): ?WarehouseData
    {
        $warehouse = Warehouse::query()->find($warehouseId);

        return $warehouse === null ? null : $this->data($warehouse);
    }

    public function forChannel(?int $channelId): array
    {
        /** @var array<int, int> $assigned warehouse id => channel priority */
        $assigned = $channelId === null
            ? []
            : DB::table('inv_channel_warehouses')->where('channel_id', $channelId)->pluck('priority', 'warehouse_id')->map(fn ($p): int => (int) $p)->all();

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->when($assigned !== [], fn ($query) => $query->whereIn('id', array_keys($assigned)))
            ->get()
            ->sortBy([
                fn (Warehouse $a, Warehouse $b): int => ($assigned[$a->id] ?? 0) <=> ($assigned[$b->id] ?? 0),
                fn (Warehouse $a, Warehouse $b): int => $a->priority <=> $b->priority,
                fn (Warehouse $a, Warehouse $b): int => $a->id <=> $b->id,
            ]);

        return $warehouses->map(fn (Warehouse $warehouse): WarehouseData => $this->data($warehouse))->values()->all();
    }

    private function data(Warehouse $warehouse): WarehouseData
    {
        return new WarehouseData(
            $warehouse->id,
            $warehouse->public_id,
            $warehouse->code,
            array_map('strval', $warehouse->getTranslations('name')),
            $warehouse->country_code,
            $warehouse->timezone,
            $warehouse->priority,
            $warehouse->is_active,
            $warehouse->is_default,
            $warehouse->toAddress()->toArray(),
        );
    }
}
