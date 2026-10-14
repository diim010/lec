<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Store;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Http\Api\V1\Resources\BrandResource;
use Modules\Catalog\Http\Api\V1\Resources\CategoryResource;

final class StoreCategoryController
{
    /**
     * Category tree. ?depth=N limits nesting (default: all levels), ?filter[parent]=<id|null>.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = Category::query()->where('is_active', true)->orderBy('path')->orderBy('position')->get();
        $depth = $request->integer('depth', 0);
        $parent = $request->query('filter.parent', $request->input('filter.parent'));

        $byParent = $categories->groupBy('parent_id');
        $build = function (?int $parentId, int $level) use (&$build, $byParent, $depth): array {
            return ($byParent[$parentId] ?? collect())->map(function (Category $category) use (&$build, $level, $depth): Category {
                $category->setRelation('children', $depth !== 0 && $level >= $depth ? collect() : collect($build($category->id, $level + 1)));

                return $category;
            })->values()->all();
        };

        $rootId = null;
        if (is_string($parent) && $parent !== '' && $parent !== 'null') {
            $match = $categories->firstWhere('public_id', $parent);
            $rootId = $match instanceof Category ? $match->id : 0;
        }

        return CategoryResource::collection(collect($build($rootId, 1)));
    }

    public function show(string $idOrSlug): JsonResource
    {
        $category = Category::query()->where('is_active', true)
            ->where(fn ($q) => Str::isUlid($idOrSlug) ? $q->where('public_id', $idOrSlug) : $q->whereRaw('slug->>? = ?', [app()->getLocale(), $idOrSlug]))
            ->firstOrFail();

        return new CategoryResource($category->load([
            'parent' => fn ($q) => $q->where('is_active', true),
            'children' => fn ($q) => $q->where('is_active', true),
        ]));
    }

    public function brands(): AnonymousResourceCollection
    {
        return BrandResource::collection(Brand::query()->where('is_active', true)->orderBy('code')->get());
    }
}
