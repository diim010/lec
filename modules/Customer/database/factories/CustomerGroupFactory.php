<?php

declare(strict_types=1);

namespace Modules\Customer\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customer\Domain\Models\CustomerGroup;

/**
 * @extends Factory<CustomerGroup>
 */
final class CustomerGroupFactory extends Factory
{
    protected $model = CustomerGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $word = fake()->unique()->lexify('grp-????');

        return ['code' => $word, 'name' => ['ru' => $word, 'en' => $word], 'is_b2b' => false, 'is_default' => false];
    }

    public function default(): static
    {
        return $this->state(['is_default' => true]);
    }

    public function b2b(): static
    {
        return $this->state(['is_b2b' => true]);
    }
}
