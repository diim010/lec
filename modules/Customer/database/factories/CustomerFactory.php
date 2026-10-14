<?php

declare(strict_types=1);

namespace Modules\Customer\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;

/**
 * @extends Factory<Customer>
 */
final class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group_id' => CustomerGroup::factory(),
            'type' => CustomerType::Person,
            'email' => fake()->unique()->safeEmail(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '+'.fake()->numerify('7##########'),
            'accepts_marketing' => false,
            'is_active' => true,
        ];
    }

    public function business(): static
    {
        return $this->state(['type' => CustomerType::Business, 'tax_id' => fake()->numerify('##########')]);
    }

    public function acceptingMarketing(): static
    {
        return $this->state(['accepts_marketing' => true, 'marketing_consent_at' => now()]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
