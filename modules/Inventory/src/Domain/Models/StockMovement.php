<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Inventory\Domain\Enums\StockMovementType;

/**
 * One immutable ledger row. Corrections are new rows (a database trigger enforces this as well).
 */
final class StockMovement extends Model
{
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $table = 'inv_stock_movements';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Stock movements are append-only.'));
        self::deleting(fn () => throw new LogicException('Stock movements are append-only.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:4',
            'balance_after' => 'decimal:4',
            'unit_cost_amount' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id')->withTrashed();
    }
}
