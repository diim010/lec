<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Tenancy\Database\Factories\DistributorFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A distributor administered by the main administrator.
 */
#[Fillable(['name', 'code', 'tenant_id', 'contact_email', 'contact_phone', 'is_active', 'notes'])]
final class Distributor extends Model
{
    /** @use HasFactory<DistributorFactory> */
    use HasFactory, HasPublicId, LogsActivity, SoftDeletes;

    protected $table = 'ten_distributors';

    protected $attributes = ['is_active' => true];

    protected static function newFactory(): DistributorFactory
    {
        return DistributorFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Stored trimmed and lowercase.
     *
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value): string => mb_strtolower(trim($value)));
    }

    /**
     * @return Attribute<?string, ?string>
     */
    protected function contactEmail(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    /**
     * @return Attribute<?string, ?string>
     */
    protected function contactPhone(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'code', 'tenant_id', 'contact_email', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
