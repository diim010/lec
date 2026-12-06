<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Campaign;

/**
 * @extends Factory<Campaign>
 */
final class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('social-camp-????'),
            'name' => ['en' => 'Social campaign', 'ru' => 'Социальная кампания'],
            'goal' => 'awareness',
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
        ];
    }
}
