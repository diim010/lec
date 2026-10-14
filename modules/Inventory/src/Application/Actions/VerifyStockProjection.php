<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;

/**
 * Audits the projections against their sources: on_hand must equal the sum of the item's movements and
 * reserved the sum of its active reservations' remaining quantity. Read-only; returns the drifting rows.
 */
final class VerifyStockProjection extends Action
{
    /**
     * @return list<array{stock_item_id: int, field: string, expected: string, actual: string}>
     */
    public function handle(): array
    {
        $drift = [];

        $onHand = DB::select(<<<'SQL'
            select i.id, i.on_hand::text as actual, coalesce(sum(m.quantity), 0)::numeric(18,4)::text as expected
            from inv_stock_items i
            left join inv_stock_movements m on m.stock_item_id = i.id
            group by i.id, i.on_hand
            having i.on_hand <> coalesce(sum(m.quantity), 0)
            SQL);

        foreach ($onHand as $row) {
            $drift[] = ['stock_item_id' => (int) $row->id, 'field' => 'on_hand', 'expected' => (string) $row->expected, 'actual' => (string) $row->actual];
        }

        $reserved = DB::select(<<<'SQL'
            select i.id, i.reserved::text as actual, coalesce(sum(r.quantity - r.consumed_quantity), 0)::numeric(18,4)::text as expected
            from inv_stock_items i
            left join inv_reservations r on r.stock_item_id = i.id and r.status = 'active'
            group by i.id, i.reserved
            having i.reserved <> coalesce(sum(r.quantity - r.consumed_quantity), 0)
            SQL);

        foreach ($reserved as $row) {
            $drift[] = ['stock_item_id' => (int) $row->id, 'field' => 'reserved', 'expected' => (string) $row->expected, 'actual' => (string) $row->actual];
        }

        return $drift;
    }
}
