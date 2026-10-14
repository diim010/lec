<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\ProductVariantFactory;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

/**
 * The sellable unit referenced by Pricing, Inventory and Sales. Prices live in Pricing (no money columns here).
 */
#[Fillable(['product_id', 'sku', 'combination_hash', 'is_default', 'name', 'barcode', 'attributes', 'weight_grams', 'position', 'is_active'])]
final class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, SoftDeletes;

    protected $table = 'catalog_product_variants';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_default' => false, 'is_active' => true, 'position' => 0, 'name' => '{}', 'attributes' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'attributes' => 'array', 'weight_grams' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsToMany<OptionValue, $this>
     */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(OptionValue::class, 'catalog_variant_option_values', 'variant_id', 'option_value_id')->withPivot('option_id');
    }

    /**
     * Explicit name, or the generated "Red · XL" label from the option values (must be eager-loaded).
     */
    public function displayName(?string $locale = null): string
    {
        $explicit = $this->getTranslation('name', $locale ?? app()->getLocale(), true);
        if ($explicit !== '') {
            return $explicit;
        }

        return $this->optionValues->map(fn (OptionValue $v): string => $v->getTranslation('label', $locale ?? app()->getLocale()))->implode(' · ');
    }
}
