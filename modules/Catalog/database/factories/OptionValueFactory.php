<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;

/** @extends Factory<OptionValue> */
final class OptionValueFactory extends Factory
{
    protected $model = OptionValue::class;

    public function definition(): array
    {
        $label = ucfirst(fake()->unique()->word());

        return ['option_id' => Option::factory(), 'code' => strtolower($label), 'label' => ['ru' => $label, 'en' => $label]];
    }
}
