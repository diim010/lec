<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Address\Address;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Inventory\Database\Factories\WarehouseFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'address', 'country_code', 'timezone', 'priority', 'is_active', 'is_default'])]
final class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory, HasPublicId, HasTranslations, KeepsSingleFlag, LogsActivity, SoftDeletes;

    protected static string $singleFlag = 'is_default';

    protected $table = 'inv_warehouses';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['address' => '{}', 'timezone' => 'UTC', 'priority' => 100, 'is_active' => true, 'is_default' => false];

    protected static function newFactory(): WarehouseFactory
    {
        return WarehouseFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['address' => 'array', 'priority' => 'integer', 'is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    /**
     * @return HasMany<StockItem, $this>
     */
    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class, 'warehouse_id');
    }

    /**
     * @return HasMany<ChannelWarehouse, $this>
     */
    public function channelAssignments(): HasMany
    {
        return $this->hasMany(ChannelWarehouse::class, 'warehouse_id');
    }

    public function toAddress(): Address
    {
        return Address::fromArray([...(array) $this->address, 'country_code' => $this->country_code]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
