<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class CurrencyPolicy extends ResourcePolicy
{
    protected string $prefix = 'localization.currencies';
}
