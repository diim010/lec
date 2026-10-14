<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Soft-deletes a warehouse that holds nothing. History (movements, reservations) keeps pointing at it.
 */
final class DeleteWarehouse extends Action
{
    /**
     * @throws DomainRuleViolation 409 when the warehouse is the default one or still holds or reserves stock
     */
    public function handle(Warehouse $warehouse): void
    {
        DB::transaction(function () use ($warehouse): void {
            // Lock the stock rows so a concurrent receipt cannot slip in between the check and the delete.
            $busy = $warehouse->stockItems()
                ->where(fn ($query) => $query->where('on_hand', '<>', 0)->orWhere('reserved', '<>', 0))
                ->lockForUpdate()
                ->exists();

            $fresh = Warehouse::query()->lockForUpdate()->find($warehouse->id);

            if ($fresh === null) {
                return;
            }

            if ($fresh->is_default) {
                throw new DomainRuleViolation(__('inventory::warehouses.errors.is_default'), 'warehouse_is_default', 409);
            }

            if ($busy) {
                throw new DomainRuleViolation(__('inventory::warehouses.errors.has_stock'), 'warehouse_has_stock', 409);
            }

            DB::table('inv_channel_warehouses')->where('warehouse_id', $fresh->id)->delete();
            $fresh->delete();
        });
    }
}
