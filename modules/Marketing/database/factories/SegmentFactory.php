<?php

declare(strict_types=1);

namespace Modules\Marketing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Marketing\Domain\Models\Segment;

/**
 * @extends Factory<Segment>
 */
final class SegmentFactory extends Factory
{
    protected $model = Segment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('segment-????'),
            'name' => ['en' => 'Segment', 'ru' => 'Сегмент'],
            'conditions' => [],
            'is_active' => true,
        ];
    }

    public function withConditions(array $conditions): static
    {
        return $this->state(fn (): array => ['conditions' => $conditions]);
    }
}
