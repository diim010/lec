<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['zone_id', 'class_id', 'code', 'name', 'rate', 'is_compound', 'priority', 'valid_from', 'valid_to', 'external_code'])]
final class TaxRate extends Model
{
    use HasPublicId, HasTranslations, LogsActivity;

    protected $table = 'tax_rates';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_compound' => false, 'priority' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_compound' => 'boolean',
            'priority' => 'integer',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    /**
     * Rates in force on a date: valid_from <= date < valid_to (open-ended when valid_to is null).
     *
     * @param  Builder<TaxRate>  $query
     */
    public function scopeActiveAt(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();

        $query->whereDate('valid_from', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>', $day));
    }

    /**
     * @return BelongsTo<TaxZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(TaxZone::class, 'zone_id');
    }

    /**
     * @return BelongsTo<TaxClass, $this>
     */
    public function taxClass(): BelongsTo
    {
        return $this->belongsTo(TaxClass::class, 'class_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
