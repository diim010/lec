<?php

declare(strict_types=1);

namespace Modules\Pricing\Infrastructure;

use Modules\Pricing\Application\Actions\AssignPriceList;
use Modules\Pricing\Application\Actions\UnassignPriceList;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Contracts\PriceListAdmin;
use Modules\Pricing\Domain\Models\PriceList;

final class EloquentPriceListAdmin implements PriceListAdmin
{
    public function assign(int $priceListId, AssignmentScope $scope, int $priority = 0): void
    {
        AssignPriceList::make()->handle(PriceList::query()->findOrFail($priceListId), $scope, $priority);
    }

    public function unassign(int $priceListId, AssignmentScope $scope): void
    {
        UnassignPriceList::make()->handle(PriceList::query()->findOrFail($priceListId), $scope);
    }
}
