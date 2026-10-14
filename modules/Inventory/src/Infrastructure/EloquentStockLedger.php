<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\Data\MovementData;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Application\Data\StockIssueData;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Application\Data\StockTransferData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Exceptions\InsufficientStock;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\ValueObjects\Quantity;

final class EloquentStockLedger implements StockLedger
{
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly StockItemLocks $locks,
        private readonly StockMutator $mutator,
    ) {}

    public function receive(StockReceiptData $data): MovementData
    {
        if (! in_array($data->type, [StockMovementType::Receipt, StockMovementType::Return], true)) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_movement_type'), 'invalid_movement_type');
        }

        $quantity = Quantity::positive($data->quantity);
        $context = $this->context($data->referenceType, $data->referenceId, $data->reason, $data->idempotencyKey, $data->createdBy, $data->unitCostAmount, $data->unitCostCurrency);

        return DB::transaction(function () use ($data, $quantity, $context): MovementData {
            $this->locks->assertWarehouseUsable($data->warehouseId, inbound: true);
            $item = $this->locks->lockOrCreate($data->warehouseId, $data->variantId);

            return $this->replayed($context, $item, $data->type, $quantity)
                ?? $this->data($this->mutator->move($item, $data->type, $quantity, $context));
        }, self::ATTEMPTS);
    }

    public function issue(StockIssueData $data): MovementData
    {
        $quantity = Quantity::positive($data->quantity);
        $context = $this->context($data->referenceType, $data->referenceId, $data->reason, $data->idempotencyKey, $data->createdBy);

        return DB::transaction(function () use ($data, $quantity, $context): MovementData {
            $this->locks->assertWarehouseUsable($data->warehouseId, inbound: false);
            $item = $this->locks->lockExisting($data->warehouseId, $data->variantId) ?? throw new InsufficientStock('0', Quantity::format($quantity));

            return $this->replayed($context, $item, StockMovementType::Issue, Quantity::negate($quantity))
                ?? $this->data($this->mutator->move($item, StockMovementType::Issue, Quantity::negate($quantity), $context));
        }, self::ATTEMPTS);
    }

    public function adjust(StockAdjustmentData $data): MovementData
    {
        if (! in_array($data->type, [StockMovementType::Adjustment, StockMovementType::Count], true)) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_movement_type'), 'invalid_movement_type');
        }

        $quantity = Quantity::of($data->quantity, signed: true);
        if (Quantity::isZero($quantity)) {
            throw new InventoryRuleViolation(__('inventory::errors.quantity_must_be_positive'), 'invalid_quantity');
        }

        $reason = trim($data->reason);
        if ($reason === '') {
            throw new InventoryRuleViolation(__('inventory::errors.reason_required'), 'reason_required');
        }

        $context = $this->context($data->referenceType, $data->referenceId, $reason, $data->idempotencyKey, $data->createdBy);

        return DB::transaction(function () use ($data, $quantity, $context): MovementData {
            $this->locks->assertWarehouseUsable($data->warehouseId, inbound: Quantity::isPositive($quantity));

            $item = Quantity::isPositive($quantity)
                ? $this->locks->lockOrCreate($data->warehouseId, $data->variantId)
                : ($this->locks->lockExisting($data->warehouseId, $data->variantId) ?? throw new InsufficientStock('0', Quantity::format(ltrim($quantity, '-'))));

            return $this->replayed($context, $item, $data->type, $quantity)
                ?? $this->data($this->mutator->move($item, $data->type, $quantity, $context));
        }, self::ATTEMPTS);
    }

    public function transfer(StockTransferData $data): array
    {
        if ($data->fromWarehouseId === $data->toWarehouseId) {
            throw new InventoryRuleViolation(__('inventory::errors.same_warehouse'), 'same_warehouse');
        }

        $quantity = Quantity::positive($data->quantity);
        $key = $this->key($data->idempotencyKey, 12);

        return DB::transaction(function () use ($data, $quantity, $key): array {
            $this->locks->assertWarehouseUsable($data->fromWarehouseId, inbound: false);
            $this->locks->assertWarehouseUsable($data->toWarehouseId, inbound: true);

            // Create the receiving row first, then lock both in id order: opposite transfers cannot deadlock.
            $this->locks->ensureExists($data->toWarehouseId, $data->variantId);
            $items = $this->locks->lockPairs([[$data->fromWarehouseId, $data->variantId], [$data->toWarehouseId, $data->variantId]]);
            $out = $items->get("{$data->fromWarehouseId}:{$data->variantId}") ?? throw new InsufficientStock('0', Quantity::format($quantity));
            $in = $items->get("{$data->toWarehouseId}:{$data->variantId}") ?? throw new InventoryRuleViolation(__('inventory::errors.unknown_variant'), 'unknown_variant');

            $reason = $this->reason($data->reason);
            $createdBy = $data->createdBy ?? $this->actor();
            $outContext = new MovementContext('inventory.transfer', $in->id, null, null, $reason, $key === null ? null : $key.':out', $createdBy);
            $inContext = new MovementContext('inventory.transfer', $out->id, null, null, $reason, $key === null ? null : $key.':in', $createdBy);

            $replayOut = $this->replayed($outContext, $out, StockMovementType::TransferOut, Quantity::negate($quantity));
            $replayIn = $this->replayed($inContext, $in, StockMovementType::TransferIn, $quantity);
            if ($replayOut !== null && $replayIn !== null) {
                return [$replayOut, $replayIn];
            }

            return [
                $this->data($this->mutator->move($out, StockMovementType::TransferOut, Quantity::negate($quantity), $outContext)),
                $this->data($this->mutator->move($in, StockMovementType::TransferIn, $quantity, $inContext)),
            ];
        }, self::ATTEMPTS);
    }

    /**
     * Same key, same effect: hand back the earlier movement. Same key, different effect: refuse.
     */
    private function replayed(MovementContext $context, StockItem $item, StockMovementType $type, string $quantity): ?MovementData
    {
        if ($context->idempotencyKey === null) {
            return null;
        }

        $existing = StockMovement::query()->where('idempotency_key', $context->idempotencyKey)->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->stock_item_id !== $item->id || $existing->type !== $type || Quantity::compare((string) $existing->quantity, $quantity) !== 0) {
            throw new InventoryRuleViolation(__('inventory::errors.idempotency_conflict'), 'idempotency_conflict', 409);
        }

        return $this->data($existing);
    }

    private function context(?string $referenceType, ?int $referenceId, ?string $reason, ?string $idempotencyKey, ?int $createdBy, ?int $unitCostAmount = null, ?string $unitCostCurrency = null): MovementContext
    {
        if ($referenceType !== null && (mb_strlen($referenceType) > 64 || $referenceType === '')) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_reference'), 'invalid_reference');
        }

        if (($unitCostAmount === null) !== ($unitCostCurrency === null) || ($unitCostAmount !== null && $unitCostAmount < 0)
            || ($unitCostCurrency !== null && preg_match('/^[A-Z]{3}$/', $unitCostCurrency) !== 1)) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_unit_cost'), 'invalid_unit_cost');
        }

        return new MovementContext(
            $referenceType, $referenceId, $unitCostAmount, $unitCostCurrency,
            $this->reason($reason), $this->key($idempotencyKey), $createdBy ?? $this->actor(),
        );
    }

    private function reason(?string $reason): ?string
    {
        $reason = $reason === null ? null : trim($reason);

        if ($reason !== null && mb_strlen($reason) > 255) {
            throw new InventoryRuleViolation(__('inventory::errors.reason_too_long'), 'reason_too_long');
        }

        return $reason === '' ? null : $reason;
    }

    private function key(?string $key, int $reserve = 0): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        if (mb_strlen($key) > 191 - $reserve) {
            throw new InventoryRuleViolation(__('inventory::errors.idempotency_key_too_long'), 'invalid_idempotency_key');
        }

        return $key;
    }

    private function actor(): ?int
    {
        $id = Auth::id();

        return is_numeric($id) ? (int) $id : null;
    }

    private function data(StockMovement $movement): MovementData
    {
        return new MovementData(
            $movement->id,
            $movement->public_id,
            $movement->stock_item_id,
            $movement->warehouse_id,
            $movement->variant_id,
            $movement->type,
            (string) $movement->quantity,
            (string) $movement->balance_after,
            $movement->reference_type,
            $movement->reference_id,
            $movement->reason,
            $movement->occurred_at->toImmutable(),
        );
    }
}
