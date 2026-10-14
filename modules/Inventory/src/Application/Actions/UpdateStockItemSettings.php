<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Domain\Enums\BackorderPolicy;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Edits the policy of a stock item (reorder point, replenishment quantity, backorders). Quantities are never
 * edited here: they change only through the ledger.
 */
final class UpdateStockItemSettings extends Action
{
    /**
     * @param  array<string, mixed>  $data  low_stock_threshold, reorder_quantity, backorder_policy
     *
     * @throws DomainRuleViolation 409 when backorders cannot be switched off because more is reserved than on hand
     */
    public function handle(StockItem $item, array $data): StockItem
    {
        return DB::transaction(function () use ($item, $data): StockItem {
            $locked = StockItem::query()->lockForUpdate()->findOrFail($item->id);

            $locked->fill(array_intersect_key($data, array_flip(['low_stock_threshold', 'reorder_quantity', 'backorder_policy'])));

            if ($locked->backorder_policy === BackorderPolicy::Deny && Quantity::compare((string) $locked->on_hand, (string) $locked->reserved) < 0) {
                throw new DomainRuleViolation(__('inventory::stock.errors.backorder_in_use'), 'backorder_in_use', 409);
            }

            $locked->save();

            return $locked->refresh();
        });
    }
}
