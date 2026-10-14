<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Infrastructure\Outbox\Outbox;
use Modules\Inventory\Application\Data\ReservationData;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Application\Data\ReservationResult;
use Modules\Inventory\Application\Data\StockShortage;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\WarehouseDirectory;
use Modules\Inventory\Domain\Enums\ReservationStatus;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Events\ReservationCreated;
use Modules\Inventory\Domain\Events\ReservationFailed;
use Modules\Inventory\Domain\Events\ReservationReleased;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\Reservation;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Locking order (deadlock-free): the per-document advisory lock first, then stock items in ascending id,
 * then the reservation rows. The ledger takes only stock-item locks in the same ascending order.
 */
final class EloquentReservationService implements ReservationService
{
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly StockItemLocks $locks,
        private readonly StockMutator $mutator,
        private readonly WarehouseDirectory $warehouses,
        private readonly Outbox $outbox,
    ) {}

    public function reserve(ReservationRequest $request): ReservationResult
    {
        $lines = $this->validated($request);

        return DB::transaction(function () use ($request, $lines): ReservationResult {
            $this->locks->lockSource($request->sourceType, $request->sourceId);

            /** @var Collection<int, Reservation> $held */
            $held = Reservation::query()
                ->where('source_type', $request->sourceType)
                ->where('source_id', $request->sourceId)
                ->whereIn('status', [ReservationStatus::Active, ReservationStatus::Consumed])
                ->get();
            $heldLines = $held->pluck('source_line_id')->map(fn ($id): int => (int) $id)->all();
            $pending = array_values(array_filter($lines, fn (ReservationLine $line): bool => ! in_array($line->lineId, $heldLines, true)));

            if ($pending === []) {
                return new ReservationResult(true, $this->data($held), [], alreadyReserved: true);
            }

            $warehouseIds = array_map(fn ($w): int => $w->id, $this->warehouses->forChannel($request->channelId));
            $items = $this->locks->lockForVariants(array_values(array_unique(array_map(fn (ReservationLine $l): int => $l->variantId, $pending))), $warehouseIds);

            [$allocations, $shortages] = $this->plan($pending, $items, $warehouseIds);

            if ($shortages !== []) {
                $this->outbox->record(new ReservationFailed($request->sourceType, $request->sourceId, array_map(fn (StockShortage $s): array => $s->jsonSerialize(), $shortages)));

                return new ReservationResult(false, [], $shortages);
            }

            $expiresAt = $request->expiresAt ?? $this->defaultExpiry();
            $created = [];

            foreach ($allocations as [$line, $item, $quantity]) {
                $reservation = Reservation::query()
                    ->where('source_type', $request->sourceType)
                    ->where('source_line_id', $line->lineId)
                    ->where('stock_item_id', $item->id)
                    ->first() ?? new Reservation(['source_type' => $request->sourceType, 'source_line_id' => $line->lineId, 'stock_item_id' => $item->id]);

                // Line ids are unique per source type; a live row owned by another document means a caller bug.
                if ($reservation->exists && $reservation->source_id !== $request->sourceId && $reservation->status === ReservationStatus::Active) {
                    throw new InventoryRuleViolation(__('inventory::errors.duplicate_line'), 'line_id_conflict', 409);
                }

                // A released/expired row of the same line is reused (the unique key is the idempotency guard).
                $reservation->forceFill([
                    'warehouse_id' => $item->warehouse_id,
                    'variant_id' => $item->variant_id,
                    'source_id' => $request->sourceId,
                    'quantity' => $quantity,
                    'consumed_quantity' => '0',
                    'status' => ReservationStatus::Active,
                    'expires_at' => $expiresAt,
                    'released_at' => null,
                    'release_reason' => null,
                ])->save();

                $this->mutator->reserve($item, $quantity, 'reservation');
                $created[] = $reservation;
            }

            $this->outbox->record(new ReservationCreated($request->sourceType, $request->sourceId, array_map(fn (Reservation $r): array => [
                'line_id' => $r->source_line_id,
                'warehouse_id' => $r->warehouse_id,
                'variant_id' => $r->variant_id,
                'quantity' => (string) $r->quantity,
            ], [...$held->all(), ...$created])));

            return new ReservationResult(true, $this->data(new Collection([...$held->all(), ...$created])));
        }, self::ATTEMPTS);
    }

    public function release(string $sourceType, int $sourceId, ?string $reason = null): void
    {
        $this->giveBack($sourceType, $sourceId, ReservationStatus::Released, $reason, onlyExpired: false);
    }

    /**
     * Sweeper entry point: releases the document's reservations whose expiry has passed.
     */
    public function expire(string $sourceType, int $sourceId): void
    {
        $this->giveBack($sourceType, $sourceId, ReservationStatus::Expired, 'expired', onlyExpired: true);
    }

    public function consume(string $sourceType, int $sourceLineId, string $quantity, ?string $idempotencyKey = null): void
    {
        $quantity = Quantity::positive($quantity);

        if ($idempotencyKey !== null && (mb_strlen($idempotencyKey) > 150 || $idempotencyKey === '')) {
            throw new InventoryRuleViolation(__('inventory::errors.idempotency_key_too_long'), 'invalid_idempotency_key');
        }

        DB::transaction(function () use ($sourceType, $sourceLineId, $quantity, $idempotencyKey): void {
            $sourceId = Reservation::query()
                ->where('source_type', $sourceType)
                ->where('source_line_id', $sourceLineId)
                ->where('status', ReservationStatus::Active)
                ->value('source_id');

            if ($sourceId === null) {
                if ($idempotencyKey !== null && $this->consumed($idempotencyKey)) {
                    return;
                }

                throw new InventoryRuleViolation(__('inventory::errors.no_active_reservation'), 'reservation_not_found', 409);
            }

            $this->locks->lockSource($sourceType, (int) $sourceId);

            $itemIds = Reservation::query()
                ->where('source_type', $sourceType)->where('source_line_id', $sourceLineId)->where('status', ReservationStatus::Active)
                ->pluck('stock_item_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $items = $this->locks->lockByIds($itemIds);

            if ($idempotencyKey !== null && $this->consumed($idempotencyKey)) {
                return;
            }

            /** @var Collection<int, Reservation> $rows */
            $rows = Reservation::query()
                ->where('source_type', $sourceType)->where('source_line_id', $sourceLineId)->where('status', ReservationStatus::Active)
                ->orderBy('id')->lockForUpdate()->get();

            $remaining = '0';
            foreach ($rows as $row) {
                $remaining = Quantity::add($remaining, $row->remaining());
            }

            if (Quantity::compare($quantity, $remaining) > 0) {
                throw new InventoryRuleViolation(__('inventory::errors.exceeds_reservation', ['reserved' => Quantity::format($remaining)]), 'quantity_exceeds_reservation', 409);
            }

            $left = $quantity;
            foreach ($rows as $row) {
                if (Quantity::isZero($left)) {
                    break;
                }

                $take = Quantity::min($row->remaining(), $left);
                $item = $items->get($row->stock_item_id);
                if ($item === null || Quantity::isZero($take)) {
                    continue;
                }

                $this->mutator->move(
                    $item,
                    StockMovementType::Issue,
                    Quantity::negate($take),
                    new MovementContext($sourceType, (int) $row->source_id, null, null, null, $idempotencyKey === null ? null : "{$idempotencyKey}#{$row->id}"),
                    Quantity::negate($take),
                );

                $consumed = Quantity::add((string) $row->consumed_quantity, $take);
                $row->forceFill([
                    'consumed_quantity' => $consumed,
                    'status' => Quantity::compare($consumed, (string) $row->quantity) === 0 ? ReservationStatus::Consumed : ReservationStatus::Active,
                ])->save();

                $left = Quantity::sub($left, $take);
            }
        }, self::ATTEMPTS);
    }

    private function giveBack(string $sourceType, int $sourceId, ReservationStatus $as, ?string $reason, bool $onlyExpired): void
    {
        DB::transaction(function () use ($sourceType, $sourceId, $as, $reason, $onlyExpired): void {
            $this->locks->lockSource($sourceType, $sourceId);

            $scope = fn () => Reservation::query()
                ->where('source_type', $sourceType)->where('source_id', $sourceId)->where('status', ReservationStatus::Active)
                ->when($onlyExpired, fn ($query) => $query->whereNotNull('expires_at')->where('expires_at', '<=', now()));

            $items = $this->locks->lockByIds($scope()->pluck('stock_item_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all());

            $rows = $scope()->orderBy('id')->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                return;
            }

            foreach ($rows as $row) {
                $remaining = $row->remaining();
                $item = $items->get($row->stock_item_id);

                if ($item instanceof StockItem && Quantity::isPositive($remaining)) {
                    $this->mutator->reserve($item, Quantity::negate($remaining), 'release');
                }

                // Part of the line already shipped: keep that part as a consumed record, drop the rest.
                $shipped = Quantity::isPositive((string) $row->consumed_quantity);
                $row->forceFill([
                    'quantity' => $shipped ? (string) $row->consumed_quantity : $row->quantity,
                    'status' => $shipped ? ReservationStatus::Consumed : $as,
                    'released_at' => now(),
                    'release_reason' => $reason === null ? null : mb_substr($reason, 0, 255),
                ])->save();
            }

            $this->outbox->record(new ReservationReleased($sourceType, $sourceId, $reason));
        }, self::ATTEMPTS);
    }

    private function consumed(string $key): bool
    {
        return DB::table('inv_stock_movements')
            ->where('idempotency_key', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $key).'#%')
            ->exists();
    }

    /**
     * Decides, in memory and without writing, which stock items serve which lines. A line is served from a single
     * warehouse when one can cover it, then split across warehouses in priority order, and finally the remainder
     * is backordered on the first warehouse that allows it. Any uncovered line makes the whole document fail.
     *
     * @param  list<ReservationLine>  $lines
     * @param  Collection<int, StockItem>  $items
     * @param  list<int>  $warehouseOrder
     * @return array{0: list<array{0: ReservationLine, 1: StockItem, 2: string}>, 1: list<StockShortage>}
     */
    private function plan(array $lines, Collection $items, array $warehouseOrder): array
    {
        $order = array_flip($warehouseOrder);
        $free = [];
        foreach ($items as $item) {
            $free[$item->id] = (string) $item->available;
        }

        $allocations = [];
        $shortages = [];

        foreach ($lines as $line) {
            $candidates = $items->filter(fn (StockItem $item): bool => $item->variant_id === $line->variantId)
                ->sortBy(fn (StockItem $item): int => $order[$item->warehouse_id] ?? PHP_INT_MAX)
                ->values();

            /** @var array<int, string> $take item id => quantity */
            $take = [];
            $remaining = $line->quantity;
            $totalFree = '0';
            foreach ($candidates as $candidate) {
                $totalFree = Quantity::add($totalFree, Quantity::max('0', $free[$candidate->id]));
            }

            $single = $candidates->first(fn (StockItem $item): bool => Quantity::compare($free[$item->id], $line->quantity) >= 0);
            if ($single !== null) {
                $take[$single->id] = $line->quantity;
                $remaining = '0';
            } else {
                foreach ($candidates as $candidate) {
                    $part = Quantity::min(Quantity::max('0', $free[$candidate->id]), $remaining);
                    if (Quantity::isPositive($part)) {
                        $take[$candidate->id] = $part;
                        $remaining = Quantity::sub($remaining, $part);
                    }
                }

                if (Quantity::isPositive($remaining) && ($backorder = $candidates->first(fn (StockItem $item): bool => $item->allowsBackorder())) !== null) {
                    $take[$backorder->id] = Quantity::add($take[$backorder->id] ?? '0', $remaining);
                    $remaining = '0';
                }
            }

            if (Quantity::isPositive($remaining)) {
                $shortages[] = new StockShortage($line->lineId, $line->variantId, Quantity::format($line->quantity), Quantity::format($totalFree));

                continue;
            }

            foreach ($take as $itemId => $quantity) {
                $free[$itemId] = Quantity::sub($free[$itemId], $quantity);
                $allocations[] = [$line, $items->firstWhere('id', $itemId), $quantity];
            }
        }

        return [$allocations, $shortages];
    }

    /**
     * @return list<ReservationLine>
     */
    private function validated(ReservationRequest $request): array
    {
        if ($request->sourceType === '' || mb_strlen($request->sourceType) > 32 || $request->sourceId < 1) {
            throw new InventoryRuleViolation(__('inventory::errors.invalid_source'), 'invalid_source');
        }

        if (count($request->lines) > (int) config('inventory.max_reservation_lines', 500)) {
            throw new InventoryRuleViolation(__('inventory::errors.too_many_lines'), 'too_many_lines');
        }

        $seen = [];
        $lines = [];
        foreach ($request->lines as $line) {
            if ($line->lineId < 1 || isset($seen[$line->lineId])) {
                throw new InventoryRuleViolation(__('inventory::errors.duplicate_line'), 'invalid_line');
            }
            $seen[$line->lineId] = true;
            $lines[] = new ReservationLine($line->lineId, $line->variantId, Quantity::positive($line->quantity));
        }

        return $lines;
    }

    private function defaultExpiry(): ?\DateTimeInterface
    {
        $minutes = config('inventory.reservation_ttl_minutes');

        return is_numeric($minutes) && (int) $minutes > 0 ? now()->addMinutes((int) $minutes) : null;
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return list<ReservationData>
     */
    private function data(Collection $reservations): array
    {
        return $reservations->map(fn (Reservation $r): ReservationData => new ReservationData(
            $r->id, $r->stock_item_id, $r->warehouse_id, $r->variant_id, $r->source_line_id, (string) $r->quantity, $r->status,
        ))->values()->all();
    }
}
