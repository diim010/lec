<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class ClickEventPolicy extends ResourcePolicy
{
    protected string $prefix = 'social.clicks';
}
