<?php

declare(strict_types=1);

namespace Modules\Marketing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Marketing\Domain\Models\Campaign;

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
            'code' => $this->faker->unique()->lexify('campaign-????'),
            'name' => ['en' => 'Campaign', 'ru' => 'Кампания'],
            'channel' => 'onsite',
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
        ];
    }
}
