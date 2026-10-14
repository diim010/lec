<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Domain\Enums\PriceModifierType;

/**
 * A library value allowed for a product option. Price modifier columns are NULL to inherit from the library value.
 */
#[Fillable(['product_option_id', 'option_value_id', 'price_modifier_type', 'price_modifier_percent', 'price_modifier_amounts', 'is_default', 'position'])]
final class ProductOptionValue extends Model
{
    public $timestamps = false;

    protected $table = 'catalog_product_option_values';

    protected $attributes = ['is_default' => false, 'position' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_modifier_type' => PriceModifierType::class,
            'price_modifier_percent' => 'decimal:4',
            'price_modifier_amounts' => 'array',
            'is_default' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductOption, $this>
     */
    public function productOption(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class);
    }

    /**
     * @return BelongsTo<OptionValue, $this>
     */
    public function optionValue(): BelongsTo
    {
        return $this->belongsTo(OptionValue::class);
    }
}
