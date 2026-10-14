<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Customer\Domain\Models\Customer;

final class CustomerPolicy extends ResourcePolicy
{
    protected string $prefix = 'customer.customers';

    /**
     * Anonymized customers hold no personal data and are immutable.
     */
    public function update(Authenticatable $user, Model $record): bool
    {
        return ! ($record instanceof Customer && $record->isAnonymized()) && parent::update($user, $record);
    }

    public function updateAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'update');
    }

    public function anonymize(Authenticatable $user, Customer $customer): bool
    {
        return ! $customer->isAnonymized() && $this->allows($user, 'anonymize');
    }

    public function export(Authenticatable $user, Customer $customer): bool
    {
        return $this->allows($user, 'export');
    }
}
