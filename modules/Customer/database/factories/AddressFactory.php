<?php

declare(strict_types=1);

namespace Modules\Customer\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;

/**
 * @extends Factory<Address>
 */
final class AddressFactory extends Factory
{
    protected $model = Address::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'label' => fake()->randomElement(['Home', 'Office']),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'line1' => fake()->streetAddress(),
            'city' => fake()->city(),
            'postcode' => fake()->numerify('######'),
            'country_code' => 'RU',
            'phone' => '+'.fake()->numerify('7##########'),
        ];
    }

    public function defaultBilling(): static
    {
        return $this->state(['is_default_billing' => true]);
    }

    public function defaultShipping(): static
    {
        return $this->state(['is_default_shipping' => true]);
    }
}
