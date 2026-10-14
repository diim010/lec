<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;

/** @extends Factory<Option> */
final class OptionFactory extends Factory
{
    protected $model = Option::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word());

        return ['code' => strtolower($name), 'name' => ['ru' => $name, 'en' => $name], 'type' => OptionType::Select];
    }

    public function ofType(OptionType $type, array $config = []): self
    {
        return $this->state(['type' => $type, 'config' => $config]);
    }

    /**
     * @param  array<string, array<string, mixed>|string>  $values  code => label or attributes
     */
    public function withValues(array $values): self
    {
        return $this->afterCreating(function (Option $option) use ($values): void {
            $sort = 0;
            foreach ($values as $code => $spec) {
                $attributes = is_array($spec) ? $spec : ['label' => ['ru' => $spec, 'en' => $spec]];
                $attributes['label'] ??= ['ru' => ucfirst((string) $code), 'en' => ucfirst((string) $code)];
                OptionValue::create(['option_id' => $option->id, 'code' => (string) $code, 'sort' => $sort++, ...$attributes]);
            }
        });
    }
}
