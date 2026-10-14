<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Pricing\Database\Factories\PriceRuleFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Conditional adjustment of the running unit price. `price_list_id = null` makes the rule global.
 *
 * conditions: {customer_group_ids, category_ids, brand_ids, product_ids, channel_ids, min_quantity}
 * action:     {type: percent_off|fixed_off|fixed_price|tier_table, value, amounts: {CUR: minor}, tiers: [{min_qty, percent}]}
 */
#[Fillable(['price_list_id', 'name', 'conditions', 'action', 'priority', 'stop_processing', 'valid_from', 'valid_to', 'is_active'])]
final class PriceRule extends Model
{
    /** @use HasFactory<PriceRuleFactory> */
    use HasFactory, HasPublicId, LogsActivity;

    protected $table = 'pricing_price_rules';

    protected $attributes = ['conditions' => '{}', 'action' => '{}', 'priority' => 0, 'stop_processing' => false, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'action' => 'array',
            'priority' => 'integer',
            'stop_processing' => 'boolean',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): PriceRuleFactory
    {
        return PriceRuleFactory::new();
    }

    /**
     * Active rules inside their validity window, in evaluation order.
     *
     * @param  Builder<PriceRule>  $query
     */
    public function scopeEffective(Builder $query, ?\DateTimeInterface $at = null): void
    {
        $at ??= now();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', $at))
            ->orderBy('priority')
            ->orderBy('id');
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
