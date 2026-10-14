<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;

/**
 * Creates or updates an address. A customer's first address always becomes the default for both types
 * (checkout needs one); a newly flagged default replaces the previous one.
 */
final class SaveAddress extends Action
{
    /**
     * @param  array<string, mixed>  $attributes  fillable Address attributes
     */
    public function handle(Customer $customer, array $attributes, ?Address $address = null): Address
    {
        return DB::transaction(function () use ($customer, $attributes, $address): Address {
            Customer::lockActive($customer->id);

            $address ??= new Address;
            $isNew = ! $address->exists;

            $address->fill($attributes);
            $address->customer_id = $customer->id;

            if ($isNew) {
                foreach (AddressType::cases() as $type) {
                    $column = $type->column();

                    if (empty($attributes[$column]) && ! $customer->addresses()->where($column, true)->exists()) {
                        $address->setAttribute($column, true);
                    }
                }
            }

            $address->save();

            return $address;
        });
    }
}
