<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Modules\Customer\Filament\Resources\Customers\Actions\AnonymizeCustomerAction;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;

final class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            AnonymizeCustomerAction::make(),
        ];
    }
}
