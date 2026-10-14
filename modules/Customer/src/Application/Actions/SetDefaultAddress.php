<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;

final class SetDefaultAddress extends Action
{
    public function handle(Address $address, AddressType $type, bool $isDefault = true): Address
    {
        return DB::transaction(function () use ($address, $type, $isDefault): Address {
            Customer::lockActive($address->customer_id);

            $address->forceFill([$type->column() => $isDefault])->save();

            return $address;
        });
    }
}
