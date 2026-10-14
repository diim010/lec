<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

#[Fillable(['attribute_id', 'code', 'label', 'swatch', 'sort'])]
final class AttributeOption extends Model
{
    use HasTranslations;

    public $timestamps = false;

    protected $table = 'catalog_attribute_options';

    /** @var list<string> */
    public array $translatable = ['label'];

    /**
     * @return BelongsTo<Attribute, $this>
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
