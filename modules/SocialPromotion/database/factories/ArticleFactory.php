<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Article;

/**
 * @extends Factory<Article>
 */
final class ArticleFactory extends Factory
{
    protected $model = Article::class;

    /**
     * Factory fixtures need workflow columns that are intentionally outside the
     * HTTP fillable allowlist; force-fill only here, never in application code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = []): Article
    {
        $article = new Article;
        $article->forceFill($attributes);

        return $article;
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => 'en',
            'slug' => $this->faker->unique()->slug(3),
            'title' => ['en' => 'How to choose a gift', 'ru' => 'Как выбрать подарок'],
            'excerpt' => ['en' => 'A short practical guide.'],
            'body' => ['en' => '## Choosing a gift\n\nRead this guide.'],
            'content_format' => 'markdown',
            'seo_title' => ['en' => 'Gift guide'],
            'seo_description' => ['en' => 'Practical gift guide.'],
            'canonical_url' => null,
            'cover_url' => null,
            'related_product_ids' => [],
            'status' => 'draft',
            'is_featured' => false,
            'allow_comments' => false,
            'reading_minutes' => 2,
        ];
    }
}
