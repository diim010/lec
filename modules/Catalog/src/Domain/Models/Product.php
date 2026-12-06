<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\ProductFactory;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * Sellable catalog item. Every sellable unit is a variant: simple/service products own exactly one
 * default variant, configurable products one per option combination (ADR "variants everywhere").
 *
 * @property int $total Aggregate row count selected by the dashboard snapshot query.
 * @property int $active Aggregate active count selected by the dashboard snapshot query.
 * @property int $drafts Aggregate draft count selected by the dashboard snapshot query.
 */
#[Fillable([
    'type', 'status', 'sku', 'name', 'slug', 'short_description', 'description', 'brand_id', 'attribute_set_id',
    'attributes', 'tax_class_id', 'uom_code', 'weight_grams', 'dimensions_mm', 'is_visible', 'published_at', 'meta',
])]
final class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'catalog_products';

    /** @var list<string> */
    public array $translatable = ['name', 'slug', 'short_description', 'description'];

    protected $attributes = [
        'type' => 'simple', 'status' => 'draft', 'uom_code' => 'pcs', 'is_visible' => true,
        'attributes' => '{}', 'slug' => '{}', 'short_description' => '{}', 'description' => '{}', 'meta' => '{}', 'lock_version' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'attributes' => 'array',
            'dimensions_mm' => 'array',
            'meta' => 'array',
            'is_visible' => 'boolean',
            'published_at' => 'datetime',
            'weight_grams' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'status', 'sku', 'name', 'brand_id', 'tax_class_id', 'is_visible'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<AttributeSet, $this>
     */
    public function attributeSet(): BelongsTo
    {
        return $this->belongsTo(AttributeSet::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'catalog_product_categories')->withPivot(['position', 'is_primary']);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasOne<ProductVariant, $this>
     */
    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /**
     * @return HasMany<ProductOption, $this>
     */
    public function productOptions(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    /**
     * @return HasMany<OptionRule, $this>
     */
    public function optionRules(): HasMany
    {
        return $this->hasMany(OptionRule::class)->orderBy('priority')->orderBy('id');
    }

    /**
     * @return HasMany<BundleItem, $this>
     */
    public function bundleItems(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'bundle_product_id')->orderBy('position');
    }

    public function isPublished(): bool
    {
        return $this->status === ProductStatus::Active && $this->is_visible
            && ($this->published_at === null || $this->published_at->isPast());
    }
}
