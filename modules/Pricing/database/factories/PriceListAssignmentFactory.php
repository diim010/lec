<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;

/** @extends Factory<PriceListAssignment> */
final class PriceListAssignmentFactory extends Factory
{
    protected $model = PriceListAssignment::class;

    public function definition(): array
    {
        return ['price_list_id' => PriceList::factory(), 'channel_id' => 1, 'priority' => 0];
    }

    public function forGroup(int $groupId): self
    {
        return $this->state(['channel_id' => null, 'customer_group_id' => $groupId]);
    }

    public function forChannel(int $channelId): self
    {
        return $this->state(['channel_id' => $channelId]);
    }

    public function forCompany(int $companyId): self
    {
        return $this->state(['channel_id' => null, 'company_id' => $companyId]);
    }
}
