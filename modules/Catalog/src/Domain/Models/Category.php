<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Database\Factories\CategoryFactory;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Spatie\Translatable\HasTranslations;

/**
 * Category tree with a materialized path ("/1/5/12/") for cheap subtree queries.
 * path/depth are maintained on save; moving a node re-paths its whole subtree in one statement.
 */
#[Fillable(['parent_id', 'position', 'name', 'slug', 'description', 'meta', 'is_active'])]
final class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, SoftDeletes;

    protected $table = 'catalog_categories';

    /** @var list<string> */
    public array $translatable = ['name', 'slug', 'description'];

    protected $attributes = ['is_active' => true, 'position' => 0, 'path' => '/', 'depth' => 0, 'slug' => '{}', 'description' => '{}', 'meta' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer', 'depth' => 'integer', 'meta' => 'array'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $category): void {
            if (! $category->exists || $category->parent_id === null || ! $category->isDirty('parent_id')) {
                return;
            }

            $parentPath = (string) self::query()->whereKey($category->parent_id)->value('path');

            if ($category->parent_id === $category->id || str_contains($parentPath, "/{$category->id}/")) {
                throw new DomainRuleViolation(__('catalog::categories.errors.cycle'), 'category_cycle');
            }
        });

        self::saved(function (self $category): void {
            $parentPath = $category->parent_id ? (string) self::query()->whereKey($category->parent_id)->value('path') : '/';
            $path = $parentPath.$category->id.'/';

            if ($category->path === $path) {
                return;
            }

            $oldPath = $category->path;
            $depth = substr_count($path, '/') - 2;
            $delta = $depth - $category->depth;

            self::query()->whereKey($category->id)->update(['path' => $path, 'depth' => $depth]);

            // A moved node drags its subtree along (old path "/1/5/" → new path "/1/9/5/").
            if ($oldPath !== '/' && $oldPath !== '') {
                DB::update(
                    'UPDATE catalog_categories SET path = ? || substr(path, ?), depth = depth + ? WHERE path LIKE ? AND id <> ?',
                    [$path, strlen($oldPath) + 1, $delta, $oldPath.'%', $category->id],
                );
            }

            $category->setAttribute('path', $path);
            $category->setAttribute('depth', $depth);
            $category->syncOriginalAttributes(['path', 'depth']);
        });
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'catalog_product_categories')->withPivot(['position', 'is_primary']);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDescendantsOf(Builder $query, self $category, bool $includeSelf = true): Builder
    {
        return $query->where('path', 'like', $category->path.'%')
            ->when(! $includeSelf, fn (Builder $q) => $q->whereKeyNot($category->id));
    }

    /**
     * Ancestor ids (root first) including this node, parsed from the materialized path.
     *
     * @return list<int>
     */
    public function pathIds(): array
    {
        return array_map('intval', array_values(array_filter(explode('/', $this->path))));
    }
}
