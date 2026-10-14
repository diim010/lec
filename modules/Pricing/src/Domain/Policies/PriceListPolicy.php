<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class PriceListPolicy extends ResourcePolicy
{
    protected string $prefix = 'pricing.price_lists';
}
