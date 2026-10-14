<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Customer\Database\Factories\CustomerGroupFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'is_b2b', 'is_default'])]
final class CustomerGroup extends Model
{
    /** @use HasFactory<CustomerGroupFactory> */
    use HasFactory, HasPublicId, HasTranslations, KeepsSingleFlag, LogsActivity;

    protected static string $singleFlag = 'is_default';

    protected $table = 'cust_customer_groups';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_b2b' => false, 'is_default' => false];

    protected static function newFactory(): CustomerGroupFactory
    {
        return CustomerGroupFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_b2b' => 'boolean', 'is_default' => 'boolean'];
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'group_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
