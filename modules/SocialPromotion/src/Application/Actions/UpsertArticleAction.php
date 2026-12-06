<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\ArticleRevision;
use Modules\SocialPromotion\Domain\Services\ContentSanitizer;

final class UpsertArticleAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Article $article, array $data, ?int $editorId = null): Article
    {
        $locale = (string) ($data['locale'] ?? config('social.default_locale', 'en'));
        $attributes = Arr::only($data, [
            'locale', 'slug', 'title', 'excerpt', 'body', 'content_format', 'seo_title',
            'seo_description', 'canonical_url', 'cover_url', 'related_product_ids',
            'is_featured', 'allow_comments',
        ]);

        $title = data_get($attributes, 'title.'.$locale);
        $slug = (string) ($attributes['slug'] ?? '');
        if (! is_string($title) || trim($title) === '' || trim($slug) === '') {
            throw new DomainRuleViolation('Default locale title and slug are required.', status: 422);
        }

        $article ??= new Article;
        $wasPublished = $article->exists && $article->status === ArticleStatus::Published;

        if ($wasPublished && $article->slug !== $slug) {
            throw new DomainRuleViolation('A published article slug is immutable.', status: 409);
        }

        if (($attributes['content_format'] ?? $article->content_format) === 'html') {
            $sanitizer = new ContentSanitizer;
            foreach (['body', 'excerpt'] as $field) {
                if (isset($attributes[$field]) && is_array($attributes[$field])) {
                    $attributes[$field] = array_map(
                        static fn (mixed $value): string => $sanitizer->sanitize((string) $value),
                        $attributes[$field],
                    );
                }
            }
        }

        $body = data_get($attributes, 'body.'.$locale, '');
        $readingMinutes = max(1, (int) ceil(Str::wordCount(strip_tags((string) $body)) / 200));
        $version = ($article->version ?: 0) + 1;

        $article->fill($attributes);
        $article->reading_minutes = $readingMinutes;
        $article->version = $version;

        if (! $article->exists) {
            $article->status = ArticleStatus::Draft;
            $article->author_id = $editorId;
        }

        $article->save();

        ArticleRevision::query()->create([
            'article_id' => $article->id,
            'version' => $article->version,
            'title' => $article->getTranslations('title'),
            'excerpt' => $article->getTranslations('excerpt'),
            'body' => $article->getTranslations('body'),
            'seo_title' => $article->getTranslations('seo_title'),
            'seo_description' => $article->getTranslations('seo_description'),
            'editor_id' => $editorId,
            'reason' => $wasPublished ? 'Edited after publication' : null,
        ]);

        if ($wasPublished) {
            $article->status = ArticleStatus::Review;
            $article->save();
        }

        return $article;
    }
}
