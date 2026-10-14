<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Pricing\Database\Factories\PriceListAssignmentFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * "This list applies when the context matches ALL non-null scope columns". Specificity weights
 * (company 8 > customer 4 > group 2 > channel 1) order the candidates, then `priority`.
 */
#[Fillable(['price_list_id', 'channel_id', 'customer_group_id', 'customer_id', 'company_id', 'priority'])]
final class PriceListAssignment extends Model
{
    /** @use HasFactory<PriceListAssignmentFactory> */
    use HasFactory, HasPublicId, LogsActivity;

    protected $table = 'pricing_price_list_assignments';

    protected $attributes = ['priority' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel_id' => 'integer',
            'customer_group_id' => 'integer',
            'customer_id' => 'integer',
            'company_id' => 'integer',
            'priority' => 'integer',
        ];
    }

    protected static function newFactory(): PriceListAssignmentFactory
    {
        return PriceListAssignmentFactory::new();
    }

    public function specificity(): int
    {
        return ($this->company_id !== null ? 8 : 0)
            + ($this->customer_id !== null ? 4 : 0)
            + ($this->customer_group_id !== null ? 2 : 0)
            + ($this->channel_id !== null ? 1 : 0);
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
