<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\BrandFactory;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'slug', 'description', 'is_active'])]
final class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, SoftDeletes;

    protected $table = 'catalog_brands';

    /** @var list<string> */
    public array $translatable = ['name', 'slug', 'description'];

    protected $attributes = ['is_active' => true, 'slug' => '{}', 'description' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
