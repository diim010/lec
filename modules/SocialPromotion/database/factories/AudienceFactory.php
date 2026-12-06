<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Audience;

/**
 * @extends Factory<Audience>
 */
final class AudienceFactory extends Factory
{
    protected $model = Audience::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('audience-????'),
            'name' => ['en' => 'Target audience', 'ru' => 'Целевая аудитория'],
            'description' => ['en' => 'Interested buyers'],
            'locale' => 'en',
            'segment_codes' => [],
            'include_keywords' => [],
            'negative_keywords' => [],
            'consent_required' => true,
            'estimated_size' => 1000,
            'is_active' => true,
        ];
    }
}
