<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

final class MetricPolicy extends ResourcePolicy
{
    protected string $prefix = 'social.metrics';

    public function import(Authenticatable $user, ?Model $snapshot = null): bool
    {
        return self::check($user, 'social.metrics.import');
    }
}
