<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class CampaignPolicy extends ResourcePolicy
{
    protected string $prefix = 'social.campaigns';
}
