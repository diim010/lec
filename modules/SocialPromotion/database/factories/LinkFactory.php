<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Link;

/**
 * @extends Factory<Link>
 */
final class LinkFactory extends Factory
{
    protected $model = Link::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => $this->faker->unique()->lexify('s????????'),
            'target_url' => 'https://example.test/'.$this->faker->slug(2),
            'utm' => ['utm_source' => 'website', 'utm_medium' => 'social'],
            'is_active' => true,
        ];
    }
}
