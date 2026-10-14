<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An option attached to a product: whether it is required, whether it multiplies variants,
 * and the subset of library values allowed for this product (with optional price overrides).
 */
#[Fillable(['product_id', 'option_id', 'is_required', 'affects_variant', 'position'])]
final class ProductOption extends Model
{
    public $timestamps = false;

    protected $table = 'catalog_product_options';

    protected $attributes = ['is_required' => true, 'affects_variant' => true, 'position' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'affects_variant' => 'boolean', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Option, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }

    /**
     * @return HasMany<ProductOptionValue, $this>
     */
    public function allowedValues(): HasMany
    {
        return $this->hasMany(ProductOptionValue::class)->orderBy('position')->orderBy('id');
    }
}
