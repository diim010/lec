<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Services\ContentSanitizer;

/** @mixin Article */
final class StoreArticleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // The storefront renders each article in its own canonical locale, not
        // in the locale of the anonymous request that happens to fetch it.
        $locale = (string) $this->locale;
        $contentFormat = (string) $this->content_format;
        $body = $this->renderTranslation('body', $locale, $contentFormat) ?? '';
        $excerpt = $this->renderTranslation('excerpt', $locale, $contentFormat);

        return [
            'id' => $this->public_id,
            'locale' => $this->locale,
            'slug' => $this->slug,
            'title' => $this->getTranslation('title', $locale),
            'excerpt' => $excerpt,
            'body' => $body,
            'content_format' => $contentFormat,
            'seo' => [
                'title' => $this->getTranslation('seo_title', $locale, true),
                'description' => $this->getTranslation('seo_description', $locale, true),
                'canonical_url' => $this->canonical_url,
            ],
            'cover_url' => $this->cover_url,
            'related_product_ids' => $this->related_product_ids,
            'is_featured' => $this->is_featured,
            'reading_minutes' => $this->reading_minutes,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }

    private function renderTranslation(string $key, string $locale, string $contentFormat): ?string
    {
        $value = $this->getTranslation($key, $locale, true);
        if ($value === null) {
            return null;
        }

        $text = (string) $value;

        if ($contentFormat === 'html') {
            return (new ContentSanitizer)->sanitize($text);
        }

        return (string) e($text);
    }
}
