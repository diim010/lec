<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Pricing\Database\Factories\PriceListFactory;
use Modules\Pricing\Domain\Enums\PriceListType;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A named set of prices in ONE currency. `parent` supplies prices the list does not define itself;
 * `auto_convert` + `conversion` price missing variants by converting another list (ADR-0004):
 * {"source_price_list_id": 1, "markup_percent": "2.5", "rounding": {"strategy": "ending", "ending": 99}}.
 */
#[Fillable(['code', 'name', 'type', 'currency', 'tax_mode', 'parent_id', 'auto_convert', 'conversion', 'priority', 'valid_from', 'valid_to', 'is_active'])]
final class PriceList extends Model
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'pricing_price_lists';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['type' => 'retail', 'tax_mode' => 'inclusive', 'auto_convert' => false, 'priority' => 0, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PriceListType::class,
            'tax_mode' => TaxMode::class,
            'auto_convert' => 'boolean',
            'conversion' => 'array',
            'priority' => 'integer',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): PriceListFactory
    {
        return PriceListFactory::new();
    }

    protected static function booted(): void
    {
        self::deleting(function (PriceList $list): void {
            if ($reason = $list->deletionBlocker()) {
                throw new DomainRuleViolation(__('pricing::errors.list_in_use_'.$reason), 'price-list-in-use', 409);
            }

            $list->assignments()->delete();
        });
    }

    /**
     * Why the list cannot be deleted ("parent" / "source"), or null. Dependent lists must be re-pointed first.
     */
    public function deletionBlocker(): ?string
    {
        if (self::query()->where('parent_id', $this->id)->exists()) {
            return 'parent';
        }

        return self::query()->where('auto_convert', true)->whereKeyNot($this->id)
            ->whereRaw("(conversion->>'source_price_list_id')::bigint = ?", [$this->id])->exists() ? 'source' : null;
    }

    /**
     * Lists that are active and inside their validity window at $at.
     *
     * @param  Builder<PriceList>  $query
     */
    public function scopeEffective(Builder $query, ?\DateTimeInterface $at = null): void
    {
        $at ??= now();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', $at));
    }

    public function sourcePriceListId(): ?int
    {
        $id = $this->conversion['source_price_list_id'] ?? null;

        return $this->auto_convert && is_numeric($id) ? (int) $id : null;
    }

    public function markupPercent(): string
    {
        $markup = $this->conversion['markup_percent'] ?? '0';

        return is_numeric($markup) ? (string) $markup : '0';
    }

    /**
     * @return array<string, mixed>
     */
    public function roundingConfig(): array
    {
        return (array) ($this->conversion['rounding'] ?? []);
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Price, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class, 'price_list_id');
    }

    /**
     * @return HasMany<PriceListAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(PriceListAssignment::class, 'price_list_id');
    }

    /**
     * @return HasMany<PriceRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(PriceRule::class, 'price_list_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
