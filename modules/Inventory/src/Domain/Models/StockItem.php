<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Inventory\Database\Factories\StockItemFactory;
use Modules\Inventory\Domain\Enums\BackorderPolicy;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Stock of one variant in one warehouse. on_hand and reserved are a projection maintained only by the
 * ledger and the reservation service (never mass-assigned); only the policy settings are editable.
 *
 * @property int $positions Aggregate row count selected by the dashboard snapshot query.
 * @property int $warehouses Aggregate distinct warehouse count selected by the dashboard snapshot query.
 * @property numeric-string $available Aggregate available balance selected by the dashboard snapshot query.
 * @property int $low_stock Aggregate low-stock count selected by the dashboard snapshot query.
 * @property int $out_of_stock Aggregate out-of-stock count selected by the dashboard snapshot query.
 */
#[Fillable(['low_stock_threshold', 'reorder_quantity', 'backorder_policy'])]
final class StockItem extends Model
{
    /** @use HasFactory<StockItemFactory> */
    use HasFactory, HasPublicId, LogsActivity;

    protected $table = 'inv_stock_items';

    protected $attributes = ['on_hand' => '0', 'reserved' => '0', 'backorder_policy' => 'deny'];

    protected static function newFactory(): StockItemFactory
    {
        return StockItemFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:4',
            'reserved' => 'decimal:4',
            'available' => 'decimal:4',
            'low_stock_threshold' => 'decimal:4',
            'reorder_quantity' => 'decimal:4',
            'backorder_policy' => BackorderPolicy::class,
            'last_movement_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id')->withTrashed();
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'stock_item_id');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'stock_item_id');
    }

    /**
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    #[Scope]
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereNotNull('low_stock_threshold')->whereColumn('available', '<=', 'low_stock_threshold');
    }

    public function isLowStock(): bool
    {
        return $this->low_stock_threshold !== null && Quantity::compare((string) $this->available, (string) $this->low_stock_threshold) <= 0;
    }

    public function allowsBackorder(): bool
    {
        return $this->backorder_policy === BackorderPolicy::Allow;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['low_stock_threshold', 'reorder_quantity', 'backorder_policy'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
