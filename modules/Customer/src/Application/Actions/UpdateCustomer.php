<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Models\Customer;

/**
 * Updates a customer; records `customer.customer.updated` (changed attribute names only)
 * and `customer.customer.group_changed` when the group moves.
 */
final class UpdateCustomer extends Action
{
    /**
     * @param  array<string, mixed>  $attributes  fillable Customer attributes
     */
    public function handle(Customer $customer, array $attributes): Customer
    {
        return DB::transaction(function () use ($customer, $attributes): Customer {
            Customer::lockActive($customer->id);

            $previousGroupId = $customer->group_id;

            $customer->fill($attributes);
            $customer->syncMarketingConsent();
            $customer->normalizeForType();

            if (! $customer->isDirty()) {
                return $customer;
            }

            $customer->save();

            $changed = array_values(array_diff(array_keys($customer->getChanges()), ['updated_at']));
            $customer->recordUpdated($changed);

            if ($customer->group_id !== $previousGroupId) {
                $customer->recordGroupChanged($previousGroupId);
            }

            $customer->releaseEvents();

            return $customer;
        });
    }
}
