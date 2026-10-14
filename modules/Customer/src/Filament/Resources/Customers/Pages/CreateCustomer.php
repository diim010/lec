<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Customer\Application\Actions\RegisterCustomer;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;

final class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $addresses = array_values($data['addresses'] ?? []);
        unset($data['addresses']);

        return RegisterCustomer::make()->handle($data, $addresses);
    }
}
