<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Money\Money;
use Modules\Core\Infrastructure\Casts\MoneyCast;
use Modules\Pricing\Database\Factories\PriceFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Price of a variant in a price list for orders of at least `min_quantity` (tiers), optionally
 * limited to a validity window. Currency always equals the list currency (enforced by SavePrice).
 *
 * @property Money|null $price
 * @property Money|null $compare_at
 */
#[Fillable(['price_list_id', 'variant_id', 'min_quantity', 'price', 'currency', 'compare_at', 'valid_from', 'valid_to'])]
final class Price extends Model
{
    /** @use HasFactory<PriceFactory> */
    use HasFactory, HasPublicId, LogsActivity;

    protected $table = 'pricing_prices';

    protected $attributes = ['min_quantity' => '1'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant_id' => 'integer',
            'min_quantity' => 'decimal:4',
            'price' => MoneyCast::class.':currency',
            'compare_at' => MoneyCast::class.':currency',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
        ];
    }

    protected static function newFactory(): PriceFactory
    {
        return PriceFactory::new();
    }

    /**
     * Rows in force at $at (validity window; null bounds are open).
     *
     * @param  Builder<Price>  $query
     */
    public function scopeEffective(Builder $query, ?\DateTimeInterface $at = null): void
    {
        $at ??= now();

        $query->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', $at));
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
        return LogOptions::defaults()->logOnly(['price_list_id', 'variant_id', 'min_quantity', 'price_amount', 'compare_at_amount', 'valid_from', 'valid_to'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
