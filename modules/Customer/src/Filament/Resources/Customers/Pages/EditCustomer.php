<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Customer\Application\Actions\UpdateCustomer;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Filament\Resources\Customers\Actions\AnonymizeCustomerAction;
use Modules\Customer\Filament\Resources\Customers\Actions\RestoreCustomerActions;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;

final class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            AnonymizeCustomerAction::make(),
            DeleteAction::make(),
            RestoreCustomerActions::single(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Customer $record */
        return UpdateCustomer::make()->handle($record, $data);
    }
}
