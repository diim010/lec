<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class OptionPolicy extends ResourcePolicy
{
    protected string $prefix = 'catalog.options';
}
