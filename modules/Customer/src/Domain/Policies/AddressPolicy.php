<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class AddressPolicy extends ResourcePolicy
{
    protected string $prefix = 'customer.addresses';
}
