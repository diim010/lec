<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Application\Actions\EnsureDefaultVariant;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Product;

/** @extends Factory<Product> */
final class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(3, true));

        return [
            'type' => ProductType::Simple,
            'status' => ProductStatus::Draft,
            'sku' => strtoupper(fake()->unique()->bothify('??-####')),
            'name' => ['ru' => $name, 'en' => $name],
            'slug' => ['en' => str($name)->slug()->toString(), 'ru' => str($name)->slug()->toString()],
            'weight_grams' => fake()->numberBetween(50, 5000),
        ];
    }

    public function configurable(): self
    {
        return $this->state(['type' => ProductType::Configurable]);
    }

    public function active(): self
    {
        return $this->state(['status' => ProductStatus::Active, 'published_at' => now()->subDay()]);
    }

    /** Simple/service products get their default variant like the SaveProduct action does. */
    public function configure(): self
    {
        return $this->afterCreating(fn (Product $product) => EnsureDefaultVariant::make()->handle($product));
    }
}
