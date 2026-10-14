<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Inventory\Domain\Enums\ReservationStatus;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Stock held for one document line in one stock item. Written only by the reservation service.
 */
final class Reservation extends Model
{
    use HasPublicId;

    protected $table = 'inv_reservations';

    protected $guarded = [];

    protected $attributes = ['consumed_quantity' => '0', 'status' => 'active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'consumed_quantity' => 'decimal:4',
            'status' => ReservationStatus::class,
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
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
     * Quantity still held (reserved but not yet shipped).
     */
    public function remaining(): string
    {
        return Quantity::sub((string) $this->quantity, (string) $this->consumed_quantity);
    }
}
