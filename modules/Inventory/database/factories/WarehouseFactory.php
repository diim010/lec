<?php

declare(strict_types=1);

namespace Modules\Inventory\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Inventory\Domain\Models\Warehouse;

/** @extends Factory<Warehouse> */
final class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'code' => strtoupper(fake()->unique()->bothify('WH-???-##')),
            'name' => ['en' => $city.' warehouse', 'ru' => 'Склад '.$city],
            'country_code' => 'DE',
            'address' => ['city' => $city, 'line1' => fake()->streetAddress(), 'postcode' => '10115'],
            'timezone' => 'Europe/Berlin',
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }

    public function default(): self
    {
        return $this->state(['is_default' => true]);
    }
}
