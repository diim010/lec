<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;

/**
 * Creates a customer with optional initial addresses and records `customer.customer.registered`.
 * Without a group the default group is used.
 */
final class RegisterCustomer extends Action
{
    /**
     * @param  array<string, mixed>  $attributes  fillable Customer attributes
     * @param  list<array<string, mixed>>  $addresses
     */
    public function handle(array $attributes, array $addresses = []): Customer
    {
        return DB::transaction(function () use ($attributes, $addresses): Customer {
            $attributes['group_id'] ??= $this->defaultGroupId();

            $customer = new Customer;
            $customer->fill($attributes);
            $customer->syncMarketingConsent();
            $customer->normalizeForType();
            $customer->save();

            $saveAddress = SaveAddress::make();
            foreach ($addresses as $address) {
                $saveAddress->handle($customer, $address);
            }

            $customer->recordRegistered();
            $customer->releaseEvents();

            return $customer;
        });
    }

    private function defaultGroupId(): int
    {
        return (int) (CustomerGroup::query()->where('is_default', true)->value('id')
            ?? CustomerGroup::query()->orderBy('id')->value('id')
            ?? throw new \LogicException('No customer group exists; run the Customer seeder or create a group first.'));
    }
}
