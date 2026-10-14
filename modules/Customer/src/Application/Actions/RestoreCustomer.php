<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Customer\Domain\Models\Customer;

/**
 * Restores a soft-deleted customer. The partial unique index on lower(email) covers active rows only,
 * so the email may have been taken in the meantime: that is a 409 domain error, never a database exception.
 */
final class RestoreCustomer extends Action
{
    public function handle(Customer $customer): Customer
    {
        return DB::transaction(function () use ($customer): Customer {
            $locked = Customer::withTrashed()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->trashed()) {
                return $locked;
            }

            $taken = Customer::query()
                ->whereRaw('lower(email) = ?', [mb_strtolower($locked->email)])
                ->whereKeyNot($locked->getKey())
                ->exists();

            if ($taken) {
                throw new DomainRuleViolation(__('customer::customers.errors.restore_email_taken'), 'customer_email_taken', 409);
            }

            $locked->restore();

            return $locked;
        });
    }
}
