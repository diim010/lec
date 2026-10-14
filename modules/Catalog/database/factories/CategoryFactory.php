<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Domain\Models\Category;

/** @extends Factory<Category> */
final class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return ['name' => ['ru' => $name, 'en' => $name], 'slug' => ['en' => str($name)->slug()->toString()]];
    }

    public function under(Category $parent): self
    {
        return $this->state(['parent_id' => $parent->id]);
    }
}
