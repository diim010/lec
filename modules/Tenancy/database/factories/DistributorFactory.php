<?php

declare(strict_types=1);

namespace Modules\Tenancy\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;

/**
 * @extends Factory<Distributor>
 */
final class DistributorFactory extends Factory
{
    protected $model = Distributor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'code' => $this->faker->unique()->lexify('dist-????'),
            'tenant_id' => null,
            'contact_email' => $this->faker->safeEmail(),
            'contact_phone' => '+1 555 0100',
            'is_active' => true,
            'notes' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->getKey()]);
    }
}
