<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;

/** @extends Factory<Price> */
final class PriceFactory extends Factory
{
    protected $model = Price::class;

    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'variant_id' => 1,
            'min_quantity' => '1',
            'price' => Money::ofMinor(100000, 'RUB'),
        ];
    }

    public function amount(int $minor, string $currency = 'RUB'): self
    {
        return $this->state(['price' => Money::ofMinor($minor, $currency)]);
    }

    public function compareAt(int $minor, string $currency = 'RUB'): self
    {
        return $this->state(['compare_at' => Money::ofMinor($minor, $currency)]);
    }

    public function tier(string $minQuantity): self
    {
        return $this->state(['min_quantity' => $minQuantity]);
    }
}
