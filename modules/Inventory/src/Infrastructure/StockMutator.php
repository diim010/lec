<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Modules\Core\Infrastructure\Outbox\Outbox;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Events\StockChanged;
use Modules\Inventory\Domain\Events\StockLow;
use Modules\Inventory\Domain\Exceptions\InsufficientStock;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Applies changes to a stock item that the caller has ALREADY locked (StockItemLocks) inside a transaction:
 * posts the ledger row, updates the projection, records the integration events and detects the
 * low-stock crossing. The database CHECK constraints are the last line of defence behind the guards here.
 */
final class StockMutator
{
    /** Keeps on_hand far from the numeric(18,4) overflow even after many large receipts. */
    private const ON_HAND_LIMIT = '9999999999999';

    public function __construct(private readonly Outbox $outbox) {}

    /**
     * Posts a movement; `$reservedDelta` lets shipping a reserved quantity shrink the reservation in the same write.
     */
    public function move(StockItem $item, StockMovementType $type, string $delta, MovementContext $context, string $reservedDelta = '0'): StockMovement
    {
        $newOnHand = Quantity::add((string) $item->on_hand, $delta);
        $newReserved = Quantity::add((string) $item->reserved, $reservedDelta);

        if (Quantity::compare(ltrim($newOnHand, '-'), self::ON_HAND_LIMIT) > 0) {
            throw new InventoryRuleViolation(__('inventory::errors.on_hand_limit'), 'quantity_out_of_range');
        }

        $this->guardCoverage($item, $newOnHand, $newReserved, ltrim($delta, '-'));

        $before = (string) $item->available;
        $now = now();

        $movement = StockMovement::query()->create([
            'stock_item_id' => $item->id,
            'warehouse_id' => $item->warehouse_id,
            'variant_id' => $item->variant_id,
            'type' => $type,
            'quantity' => $delta,
            'balance_after' => $newOnHand,
            'reference_type' => $context->referenceType,
            'reference_id' => $context->referenceId,
            'unit_cost_amount' => $context->unitCostAmount,
            'unit_cost_currency' => $context->unitCostCurrency,
            'reason' => $context->reason,
            'idempotency_key' => $context->idempotencyKey,
            'created_by' => $context->createdBy,
            'occurred_at' => $now,
        ]);

        $item->forceFill([
            'on_hand' => $newOnHand,
            'reserved' => $newReserved,
            'last_movement_id' => $movement->id,
            'last_movement_at' => $now,
        ])->save();
        $item->refresh();

        $this->announce($item, $movement->id, $type->value, $before);

        return $movement;
    }

    /**
     * Moves only `reserved` (reserve or release); the ledger is untouched because on-hand did not change.
     */
    public function reserve(StockItem $item, string $reservedDelta, string $changeType): void
    {
        $newReserved = Quantity::add((string) $item->reserved, $reservedDelta);

        if (Quantity::isNegative($newReserved)) {
            throw new InventoryRuleViolation(__('inventory::errors.reserved_negative'), 'reservation_underflow', 409);
        }

        $this->guardCoverage($item, (string) $item->on_hand, $newReserved, ltrim($reservedDelta, '-'));

        $before = (string) $item->available;

        $item->forceFill(['reserved' => $newReserved])->save();
        $item->refresh();

        $this->announce($item, null, $changeType, $before);
    }

    private function guardCoverage(StockItem $item, string $onHand, string $reserved, string $requested): void
    {
        if (! $item->allowsBackorder() && Quantity::compare($onHand, $reserved) < 0) {
            throw new InsufficientStock(Quantity::format(Quantity::max('0', Quantity::sub((string) $item->on_hand, (string) $item->reserved))), Quantity::format($requested));
        }
    }

    private function announce(StockItem $item, ?int $movementId, string $changeType, string $availableBefore): void
    {
        $this->outbox->record(new StockChanged(
            $item->id, $item->warehouse_id, $item->variant_id, $item->sku,
            (string) $item->on_hand, (string) $item->reserved, (string) $item->available, $movementId, $changeType,
        ));

        // Fire once on the way down: already at or below the reorder point means the signal went out earlier.
        if ($item->low_stock_threshold !== null
            && Quantity::compare($availableBefore, (string) $item->low_stock_threshold) > 0
            && Quantity::compare((string) $item->available, (string) $item->low_stock_threshold) <= 0) {
            $this->outbox->record(new StockLow(
                $item->id, $item->warehouse_id, $item->variant_id, $item->sku, (string) $item->available, (string) $item->low_stock_threshold,
            ));
        }
    }
}
