<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Replaces the set of warehouses that serve one channel (priority 1 = served first).
 */
final class AssignChannelWarehouses extends Action
{
    /**
     * @param  array<int, int>  $assignments  warehouse id => priority
     */
    public function handle(int $channelId, array $assignments): void
    {
        if (count($assignments) > 100) {
            throw new InventoryRuleViolation(__('inventory::errors.too_many_warehouses'), 'too_many_warehouses');
        }

        DB::transaction(function () use ($channelId, $assignments): void {
            $known = Warehouse::query()->whereIn('id', array_keys($assignments))->pluck('id')->all();

            if (count($known) !== count($assignments)) {
                throw new InventoryRuleViolation(__('inventory::errors.unknown_warehouse'), 'unknown_warehouse');
            }

            DB::table('inv_channel_warehouses')->where('channel_id', $channelId)->delete();
            DB::table('inv_channel_warehouses')->insert(array_map(
                fn (int $warehouseId, int $priority): array => ['channel_id' => $channelId, 'warehouse_id' => $warehouseId, 'priority' => $priority],
                array_keys($assignments),
                array_values($assignments),
            ));
        });
    }

    /**
     * Replaces the channels a warehouse serves, keeping every other warehouse's assignment of those channels.
     *
     * @param  array<int, int>  $channels  channel id => priority
     */
    public static function forWarehouse(Warehouse $warehouse, array $channels): void
    {
        DB::table('inv_channel_warehouses')->where('warehouse_id', $warehouse->id)->delete();

        if ($channels !== []) {
            DB::table('inv_channel_warehouses')->insert(array_map(
                fn (int $channelId, int $priority): array => ['channel_id' => $channelId, 'warehouse_id' => $warehouse->id, 'priority' => $priority],
                array_keys($channels),
                array_values($channels),
            ));
        }
    }
}
