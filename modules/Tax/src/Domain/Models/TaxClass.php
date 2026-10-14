<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Tax\Domain\Enums\TaxClassKind;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'kind', 'is_active', 'is_default'])]
final class TaxClass extends Model
{
    use HasPublicId, HasTranslations, KeepsSingleFlag, LogsActivity;

    protected static string $singleFlag = 'is_default';

    protected $table = 'tax_classes';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['kind' => 'standard', 'is_active' => true, 'is_default' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => TaxClassKind::class, 'is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::deleting(function (TaxClass $class): void {
            if ($class->isInUse()) {
                throw new DomainRuleViolation(__('tax::classes.delete_blocked'), 'tax-class-in-use', 409);
            }
        });
    }

    /**
     * A default class or a class with rates cannot be removed — deactivate it instead.
     */
    public function isInUse(): bool
    {
        return $this->is_default || $this->rates()->exists();
    }

    /**
     * @return HasMany<TaxRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(TaxRate::class, 'class_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
