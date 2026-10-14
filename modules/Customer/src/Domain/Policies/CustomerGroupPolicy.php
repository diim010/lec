<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Customer\Domain\Models\CustomerGroup;

final class CustomerGroupPolicy extends ResourcePolicy
{
    protected string $prefix = 'customer.groups';

    /**
     * The default group is the fallback for every new customer and cannot be removed.
     */
    public function delete(Authenticatable $user, Model $record): bool
    {
        return ! ($record instanceof CustomerGroup && $record->is_default) && parent::delete($user, $record);
    }
}
