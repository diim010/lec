<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Domain\Enums\AttributeType;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

/**
 * Descriptive characteristic (weight, material) for filtering/specs; unlike options it never changes the variant.
 */
#[Fillable(['code', 'name', 'type', 'unit_code', 'is_translatable', 'is_filterable', 'is_searchable', 'is_comparable', 'is_visible_on_storefront', 'validation', 'sort'])]
final class Attribute extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'catalog_attributes';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['type' => 'text', 'validation' => '{}', 'sort' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'is_translatable' => 'boolean',
            'is_filterable' => 'boolean',
            'is_searchable' => 'boolean',
            'is_comparable' => 'boolean',
            'is_visible_on_storefront' => 'boolean',
            'validation' => 'array',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<AttributeOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class)->orderBy('sort');
    }
}
