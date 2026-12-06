<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Article;

/** @mixin Article */
final class ArticleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $this->public_id,
            'locale' => $this->locale,
            'slug' => $this->slug,
            'title' => $this->getTranslation('title', $locale),
            'excerpt' => $this->getTranslation('excerpt', $locale, true),
            'body' => $this->getTranslation('body', $locale, true),
            'titles' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('title')),
            'excerpts' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('excerpt')),
            'bodies' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('body')),
            'content_format' => $this->content_format,
            'seo_title' => $this->getTranslation('seo_title', $locale, true),
            'seo_description' => $this->getTranslation('seo_description', $locale, true),
            'canonical_url' => $this->canonical_url,
            'cover_url' => $this->cover_url,
            'related_product_ids' => $this->related_product_ids,
            'status' => $this->status->value,
            'is_featured' => $this->is_featured,
            'allow_comments' => $this->allow_comments,
            'reading_minutes' => $this->reading_minutes,
            'views_count' => $this->views_count,
            'version' => $this->version,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
