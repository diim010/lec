<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;

final class UnassignPriceList extends Action
{
    public function handle(PriceList $list, AssignmentScope $scope): void
    {
        PriceListAssignment::query()
            ->where('price_list_id', $list->id)
            ->where('channel_id', $scope->channelId)
            ->where('customer_group_id', $scope->customerGroupId)
            ->where('customer_id', $scope->customerId)
            ->where('company_id', $scope->companyId)
            ->get()
            ->each->delete();
    }
}
