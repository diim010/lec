<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Store;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Http\Api\V1\Resources\StoreArticleResource;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

final class ArticleController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = QueryBuilder::for(Article::query()->where('status', ArticleStatus::Published), $request)
            ->allowedFilters(
                AllowedFilter::exact('locale'),
                AllowedFilter::exact('is_featured'),
            )
            ->allowedSorts('published_at', 'reading_minutes')
            ->defaultSort('-published_at');

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 50);

        return StoreArticleResource::collection($query->paginate($perPage)->withQueryString());
    }

    public function show(string $locale, string $slug): JsonResource
    {
        $article = Article::query()
            ->where('status', ArticleStatus::Published)
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->firstOrFail();

        return new StoreArticleResource($article);
    }
}
