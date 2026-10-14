<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'iso3', 'numeric_code', 'name', 'phone_code', 'currency_code', 'is_eu', 'address_format', 'is_active'])]
final class Country extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'loc_countries';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_eu' => false, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_eu' => 'boolean', 'is_active' => 'boolean', 'address_format' => 'array'];
    }

    /**
     * @return HasMany<Region, $this>
     */
    public function regions(): HasMany
    {
        return $this->hasMany(Region::class, 'country_code', 'code');
    }
}
