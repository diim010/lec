<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pricing\Domain\Models\PriceRule;

/** @extends Factory<PriceRule> */
final class PriceRuleFactory extends Factory
{
    protected $model = PriceRule::class;

    public function definition(): array
    {
        return [
            'price_list_id' => null,
            'name' => 'Rule '.fake()->unique()->numerify('###'),
            'conditions' => [],
            'action' => ['type' => 'percent_off', 'value' => '10'],
            'priority' => 0,
            'stop_processing' => false,
            'is_active' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<string, mixed>  $conditions
     */
    public function acting(array $action, array $conditions = []): self
    {
        return $this->state(['action' => $action, 'conditions' => $conditions]);
    }
}
