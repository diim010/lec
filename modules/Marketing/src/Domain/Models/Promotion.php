<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Marketing\Database\Factories\PromotionFactory;
use Modules\Marketing\Domain\Enums\PromotionMatchMode;
use Modules\Marketing\Domain\Enums\PromotionStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * Promotion rule: conditions + actions, deterministic priority and stackability.
 * Calculation lives in Modules\Marketing\Application\Actions\EvaluatePromotions.
 */
#[Fillable([
    'code', 'name', 'status', 'priority', 'match_mode', 'conditions', 'actions',
    'is_stackable', 'stop_further_rules', 'valid_from', 'valid_to',
])]
final class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'mkt_promotions';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = [
        'status' => 'scheduled',
        'priority' => 0,
        'match_mode' => 'all',
        'conditions' => '[]',
        'actions' => '[]',
        'is_stackable' => false,
        'stop_further_rules' => false,
    ];

    protected static function newFactory(): PromotionFactory
    {
        return PromotionFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PromotionStatus::class,
            'match_mode' => PromotionMatchMode::class,
            'conditions' => 'array',
            'actions' => 'array',
            'is_stackable' => 'boolean',
            'stop_further_rules' => 'boolean',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Promotion>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', PromotionStatus::Active)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', now()));
    }

    /**
     * @return BelongsToMany<Campaign, $this>
     */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'mkt_campaign_promotions');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['code', 'status', 'priority', 'conditions', 'actions', 'is_stackable', 'stop_further_rules'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
