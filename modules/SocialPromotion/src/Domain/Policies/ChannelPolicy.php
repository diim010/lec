<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

final class ChannelPolicy extends ResourcePolicy
{
    protected string $prefix = 'social.channels';

    public function killSwitch(Authenticatable $user, ?Model $channel = null): bool
    {
        return self::check($user, 'social.channels.kill_switch');
    }
}
