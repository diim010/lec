<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;

/** @extends Factory<ProductVariant> */
final class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        $sku = strtoupper(fake()->unique()->bothify('V?-####'));

        return [
            'product_id' => Product::factory(),
            'sku' => $sku,
            'combination_hash' => CombinationHash::of([fake()->unique()->numberBetween(1, 1_000_000)]),
        ];
    }
}
