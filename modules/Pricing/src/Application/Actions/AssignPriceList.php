<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;

/**
 * Assigns a price list to a scope (idempotent per list + exact scope; re-assigning updates the priority).
 */
final class AssignPriceList extends Action
{
    public function handle(PriceList $list, AssignmentScope $scope, int $priority = 0): PriceListAssignment
    {
        return DB::transaction(function () use ($list, $scope, $priority): PriceListAssignment {
            $assignment = PriceListAssignment::query()
                ->where('price_list_id', $list->id)
                ->where('channel_id', $scope->channelId)
                ->where('customer_group_id', $scope->customerGroupId)
                ->where('customer_id', $scope->customerId)
                ->where('company_id', $scope->companyId)
                ->first() ?? new PriceListAssignment;

            $assignment->fill([
                'price_list_id' => $list->id,
                'channel_id' => $scope->channelId,
                'customer_group_id' => $scope->customerGroupId,
                'customer_id' => $scope->customerId,
                'company_id' => $scope->companyId,
                'priority' => max(-32768, min(32767, $priority)),
            ])->save();

            return $assignment;
        });
    }
}
