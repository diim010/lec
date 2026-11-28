<?php

declare(strict_types=1);

namespace Modules\Marketing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Marketing\Domain\Enums\PromotionStatus;
use Modules\Marketing\Domain\Models\Promotion;

/**
 * @extends Factory<Promotion>
 */
final class PromotionFactory extends Factory
{
    protected $model = Promotion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('promo-????'),
            'name' => ['en' => 'Promotion', 'ru' => 'Акция'],
            'status' => PromotionStatus::Active,
            'priority' => 0,
            'match_mode' => 'all',
            'conditions' => [],
            'actions' => [],
            'is_stackable' => false,
            'stop_further_rules' => false,
            'valid_from' => null,
            'valid_to' => null,
        ];
    }

    public function percentOff(string $percent): static
    {
        return $this->state(fn (): array => ['actions' => [['type' => 'percent_off', 'value' => $percent]]]);
    }

    public function withConditions(array $conditions): static
    {
        return $this->state(fn (): array => ['conditions' => $conditions]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => ['status' => PromotionStatus::Paused]);
    }
}
