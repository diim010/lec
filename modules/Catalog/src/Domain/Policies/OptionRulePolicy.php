<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class OptionRulePolicy extends ResourcePolicy
{
    protected string $prefix = 'catalog.products';
}
