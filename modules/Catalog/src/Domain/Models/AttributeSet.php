<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name'])]
final class AttributeSet extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'catalog_attribute_sets';

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * @return BelongsToMany<Attribute, $this>
     */
    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'catalog_attribute_set_attributes', 'attribute_set_id', 'attribute_id')
            ->withPivot(['group_code', 'is_required', 'sort'])
            ->orderByPivot('sort');
    }
}
