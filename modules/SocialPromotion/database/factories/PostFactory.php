<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Post;

/**
 * @extends Factory<Post>
 */
final class PostFactory extends Factory
{
    protected $model = Post::class;

    /**
     * Factory fixtures need workflow columns that are intentionally outside the
     * HTTP fillable allowlist; force-fill only here, never in application code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = []): Post
    {
        $post = new Post;
        $post->forceFill($attributes);

        return $post;
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = $this->faker->unique()->slug(3);

        return [
            'slug' => $slug,
            'channel_id' => Channel::factory(),
            'campaign_code' => 'spring-launch',
            'audience_id' => null,
            'title' => ['en' => 'Spring launch', 'ru' => 'Весенний запуск'],
            'caption' => ['en' => 'Discover the new collection.'],
            'media' => [],
            'link_url' => 'https://example.test/blog/'.$slug,
            'utm_source' => 'website',
            'utm_medium' => 'social',
            'utm_campaign' => 'spring-launch',
            'utm_term' => null,
            'utm_content' => $slug,
            'status' => 'draft',
        ];
    }
}
