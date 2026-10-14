<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Models\Category;

/**
 * Sibling bookkeeping for the category tree screen: who can move up / down, and swapping positions.
 */
final class CategoryTree
{
    /**
     * Tree order for SQL: ancestors' positions joined along the materialized path.
     */
    public const ORDER_SQL = "(SELECT string_agg(lpad(a.position::text, 6, '0') || lpad(a.id::text, 10, '0'), '/' ORDER BY a.depth) FROM catalog_categories a WHERE catalog_categories.path LIKE a.path || '%' AND a.deleted_at IS NULL)";

    /**
     * Sibling ids per parent in display order, memoised for the request (one query for all rows).
     *
     * @return array<int|string, list<int>>
     */
    public static function siblings(): array
    {
        $key = 'catalog.ui.category.siblings';

        if (! app()->bound($key)) {
            $groups = [];
            foreach (Category::query()->orderBy('position')->orderBy('id')->get(['id', 'parent_id']) as $category) {
                $groups[$category->parent_id ?? 'root'][] = $category->id;
            }
            app()->instance($key, $groups);
        }

        return app($key);
    }

    public static function canMove(Category $category, int $direction): bool
    {
        $siblings = self::siblings()[$category->parent_id ?? 'root'] ?? [];
        $index = array_search($category->id, $siblings, true);

        return $index !== false && isset($siblings[$index + $direction]);
    }

    /**
     * Moves a category one place up (-1) or down (+1) among its siblings by renumbering them.
     */
    public static function move(Category $category, int $direction): void
    {
        DB::transaction(function () use ($category, $direction): void {
            $ids = Category::query()
                ->where('parent_id', $category->parent_id)
                ->orderBy('position')->orderBy('id')
                ->pluck('id')->map(fn ($id): int => (int) $id)->all();

            $index = array_search($category->id, $ids, true);
            if ($index === false || ! isset($ids[$index + $direction])) {
                return;
            }

            [$ids[$index], $ids[$index + $direction]] = [$ids[$index + $direction], $ids[$index]];

            foreach ($ids as $position => $id) {
                Category::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        app()->forgetInstance('catalog.ui.category.siblings');
    }

    /**
     * Possible parents for a category: every category except itself and its descendants.
     *
     * @return array<int, string>
     */
    public static function parentOptions(?Category $category): array
    {
        $options = CatalogLookups::categoryOptions();

        if ($category === null) {
            return $options;
        }

        $excluded = Category::query()->descendantsOf($category)->pluck('id')->all();

        return array_diff_key($options, array_flip($excluded));
    }
}
