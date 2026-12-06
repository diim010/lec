<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Inventory\Application\Data\MovementData;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Application\Data\StockTransferData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Http\Api\V1\Resources\StockMovementResource;
use Modules\Inventory\Infrastructure\ValidQuantity;

/**
 * Ledger writes: receive, adjust, transfer. Each is authorised by its own ability, resolved from a warehouse
 * public id and a SKU, and made durable-idempotent by mapping the Idempotency-Key header (scoped to the caller)
 * to the movement's own unique key.
 */
final class StockOperationController
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ProductCatalog $catalog,
    ) {}

    public function receive(Request $request): JsonResponse
    {
        Gate::authorize('receive', StockItem::class);

        $data = $request->validate([
            ...$this->target(),
            'quantity' => ['required', new ValidQuantity],
            'unit_cost' => ['sometimes', 'nullable', 'array'],
            'unit_cost.amount' => ['required_with:unit_cost', 'integer', 'min:0', 'max:9000000000000000'],
            'unit_cost.currency' => ['required_with:unit_cost', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'reason' => ['nullable', 'string', 'max:255'],
            'reference_type' => ['nullable', 'string', 'max:64'],
            'reference_id' => ['nullable', 'integer', 'min:1', 'max:9000000000000000'],
        ]);

        $movement = $this->ledger->receive(new StockReceiptData(
            warehouseId: $this->warehouse($data['warehouse'])->id,
            variantId: $this->variantId($data['sku']),
            quantity: (string) $data['quantity'],
            referenceType: $data['reference_type'] ?? null,
            referenceId: isset($data['reference_id']) ? (int) $data['reference_id'] : null,
            unitCostAmount: isset($data['unit_cost']) ? (int) $data['unit_cost']['amount'] : null,
            unitCostCurrency: $data['unit_cost']['currency'] ?? null,
            reason: $data['reason'] ?? null,
            idempotencyKey: $this->key($request),
            createdBy: $request->user()?->getAuthIdentifier() === null ? null : (int) $request->user()->getAuthIdentifier(),
        ));

        return $this->created($movement);
    }

    public function adjust(Request $request): JsonResponse
    {
        Gate::authorize('adjust', StockItem::class);

        $data = $request->validate([
            ...$this->target(),
            'quantity' => ['required', new ValidQuantity(signed: true)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $movement = $this->ledger->adjust(new StockAdjustmentData(
            warehouseId: $this->warehouse($data['warehouse'])->id,
            variantId: $this->variantId($data['sku']),
            quantity: (string) $data['quantity'],
            reason: $data['reason'],
            idempotencyKey: $this->key($request),
            createdBy: $request->user()?->getAuthIdentifier() === null ? null : (int) $request->user()->getAuthIdentifier(),
        ));

        return $this->created($movement);
    }

    public function transfer(Request $request): JsonResponse
    {
        Gate::authorize('transfer', StockItem::class);

        $data = $request->validate([
            'from_warehouse' => ['required', 'string', 'size:26', Rule::exists('inv_warehouses', 'public_id')->whereNull('deleted_at')],
            'to_warehouse' => ['required', 'string', 'size:26', 'different:from_warehouse', Rule::exists('inv_warehouses', 'public_id')->whereNull('deleted_at')],
            'sku' => ['required', 'string', 'max:64'],
            'quantity' => ['required', new ValidQuantity],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        [$out, $in] = $this->ledger->transfer(new StockTransferData(
            fromWarehouseId: $this->warehouse($data['from_warehouse'])->id,
            toWarehouseId: $this->warehouse($data['to_warehouse'])->id,
            variantId: $this->variantId($data['sku']),
            quantity: (string) $data['quantity'],
            reason: $data['reason'] ?? null,
            idempotencyKey: $this->key($request),
            createdBy: $request->user()?->getAuthIdentifier() === null ? null : (int) $request->user()->getAuthIdentifier(),
        ));

        return StockMovementResource::collection($this->load([$out, $in]))->response()->setStatusCode(201);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function target(): array
    {
        return [
            'warehouse' => ['required', 'string', 'size:26', Rule::exists('inv_warehouses', 'public_id')->whereNull('deleted_at')],
            'sku' => ['required', 'string', 'max:64'],
        ];
    }

    private function warehouse(string $publicId): Warehouse
    {
        return Warehouse::query()->where('public_id', $publicId)->firstOrFail();
    }

    private function variantId(string $sku): int
    {
        $variant = $this->catalog->findVariantBySku($sku);

        return $variant === null
            ? throw ValidationException::withMessages(['sku' => [__('inventory::errors.unknown_variant')]])
            : $variant->id;
    }

    /**
     * The movement's durable idempotency key: the header, scoped to the caller so keys never collide across tokens.
     */
    private function key(Request $request): ?string
    {
        $header = $request->header('Idempotency-Key');

        if (! is_string($header) || $header === '') {
            return null;
        }

        return 'api:'.hash('sha256', ($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$header);
    }

    private function created(MovementData $movement): JsonResponse
    {
        return (new StockMovementResource($this->load([$movement])[0]))->response()->setStatusCode(201);
    }

    /**
     * @param  list<MovementData>  $movements
     * @return list<StockMovement>
     */
    private function load(array $movements): array
    {
        $rows = StockMovement::query()->with(['warehouse', 'stockItem'])->whereIn('id', array_map(fn (MovementData $m): int => $m->id, $movements))->get()->keyBy('id');

        return array_map(fn (MovementData $m): StockMovement => $rows->get($m->id), $movements);
    }
}
