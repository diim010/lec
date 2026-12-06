<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Channel;

/**
 * @extends Factory<Channel>
 */
final class ChannelFactory extends Factory
{
    protected $model = Channel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('channel-????'),
            'name' => ['en' => 'Social channel', 'ru' => 'Социальный канал'],
            'platform' => 'website',
            'status' => 'active',
            'timezone' => 'UTC',
            'locale' => 'en',
            'reach_factor' => 100,
            'base_url' => 'https://example.test',
            'is_active' => true,
        ];
    }
}
