<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

final class PostPolicy extends ResourcePolicy
{
    protected string $prefix = 'social.posts';

    public function approve(Authenticatable $user, Model $post): bool
    {
        return self::check($user, 'social.posts.approve');
    }

    public function publish(Authenticatable $user, Model $post): bool
    {
        return self::check($user, 'social.posts.publish');
    }

    public function schedule(Authenticatable $user, Model $post): bool
    {
        return self::check($user, 'social.posts.publish');
    }

    public function submit(Authenticatable $user, Model $post): bool
    {
        return self::check($user, 'social.posts.update');
    }
}
