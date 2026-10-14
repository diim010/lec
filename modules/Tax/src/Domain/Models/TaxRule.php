<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Tax\Domain\Enums\TaxRuleType;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['name', 'type', 'conditions', 'action', 'legal_note', 'priority', 'stop_processing', 'valid_from', 'valid_to', 'is_active'])]
final class TaxRule extends Model
{
    use HasPublicId, HasTranslations, LogsActivity;

    protected $table = 'tax_rules';

    /** @var list<string> */
    public array $translatable = ['legal_note'];

    protected $attributes = ['conditions' => '{}', 'action' => '{}', 'priority' => 0, 'stop_processing' => true, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TaxRuleType::class,
            'conditions' => 'array',
            'action' => 'array',
            'priority' => 'integer',
            'stop_processing' => 'boolean',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Active rules in force on a date, in evaluation order (lowest priority number first).
     *
     * @param  Builder<TaxRule>  $query
     */
    public function scopeApplicableAt(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $day))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>', $day))
            ->orderBy('priority')
            ->orderBy('id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
