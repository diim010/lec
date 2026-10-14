<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class PriceRulePolicy extends ResourcePolicy
{
    protected string $prefix = 'pricing.rules';
}
