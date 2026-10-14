<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which warehouses serve a sales channel, best first. Read model: writes go through AssignChannelWarehouses
 * (composite key, replaced as a set).
 */
final class ChannelWarehouse extends Model
{
    protected $table = 'inv_channel_warehouses';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel_id' => 'integer', 'warehouse_id' => 'integer', 'priority' => 'integer'];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
