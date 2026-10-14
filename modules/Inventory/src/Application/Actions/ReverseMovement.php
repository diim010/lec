<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Inventory\Application\Data\MovementData;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Corrects a manual adjustment/count by posting the opposite movement (the ledger is never edited).
 * A movement can be reversed once: the reversal's idempotency key is derived from the original.
 */
final class ReverseMovement extends Action
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function handle(StockMovement $movement, string $reason, ?int $createdBy = null): MovementData
    {
        if (! $movement->type->isReversible()) {
            throw new InventoryRuleViolation(__('inventory::movements.errors.not_reversible'), 'movement_not_reversible', 409);
        }

        $key = 'reversal:'.$movement->id;

        if (StockMovement::query()->where('idempotency_key', $key)->exists()) {
            throw new InventoryRuleViolation(__('inventory::movements.errors.already_reversed'), 'movement_already_reversed', 409);
        }

        return $this->ledger->adjust(new StockAdjustmentData(
            warehouseId: $movement->warehouse_id,
            variantId: $movement->variant_id,
            quantity: Quantity::negate((string) $movement->quantity),
            reason: $reason,
            referenceType: 'inventory.movement_reversal',
            referenceId: $movement->id,
            idempotencyKey: $key,
            createdBy: $createdBy,
            type: $movement->type,
        ));
    }
}
