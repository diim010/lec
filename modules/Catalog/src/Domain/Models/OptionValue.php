<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\OptionValueFactory;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

#[Fillable([
    'option_id', 'code', 'label', 'swatch', 'price_modifier_type', 'price_modifier_percent', 'price_modifier_amounts',
    'weight_modifier_grams', 'sku_suffix', 'sort', 'is_active',
])]
final class OptionValue extends Model
{
    /** @use HasFactory<OptionValueFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, SoftDeletes;

    protected $table = 'catalog_option_values';

    /** @var list<string> */
    public array $translatable = ['label'];

    protected $attributes = ['price_modifier_type' => 'none', 'weight_modifier_grams' => 0, 'sort' => 0, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_modifier_type' => PriceModifierType::class,
            'price_modifier_percent' => 'decimal:4',
            'price_modifier_amounts' => 'array',
            'weight_modifier_grams' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Option, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }
}
