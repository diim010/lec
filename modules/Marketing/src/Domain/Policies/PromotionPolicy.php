<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class PromotionPolicy extends ResourcePolicy
{
    protected string $prefix = 'marketing.promotions';
}
