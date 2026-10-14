<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class TaxClassPolicy extends ResourcePolicy
{
    protected string $prefix = 'tax.classes';
}
