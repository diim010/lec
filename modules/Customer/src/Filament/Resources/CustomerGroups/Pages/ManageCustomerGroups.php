<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\CustomerGroups\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Customer\Filament\Resources\CustomerGroups\CustomerGroupResource;

final class ManageCustomerGroups extends ManageRecords
{
    protected static string $resource = CustomerGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')];
    }
}
