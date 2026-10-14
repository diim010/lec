<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'priority', 'is_active'])]
final class TaxZone extends Model
{
    use HasPublicId, HasTranslations, LogsActivity;

    protected $table = 'tax_zones';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['priority' => 0, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['priority' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::deleting(function (TaxZone $zone): void {
            if ($zone->rates()->exists()) {
                throw new DomainRuleViolation(__('tax::zones.delete_blocked'), 'tax-zone-in-use', 409);
            }
        });
    }

    /**
     * @return HasMany<TaxZoneMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(TaxZoneMember::class, 'zone_id');
    }

    /**
     * @return HasMany<TaxRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(TaxRate::class, 'zone_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
