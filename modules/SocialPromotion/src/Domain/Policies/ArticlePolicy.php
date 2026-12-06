<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

final class ArticlePolicy extends ResourcePolicy
{
    protected string $prefix = 'social.articles';

    public function publish(Authenticatable $user, Model $article): bool
    {
        return self::check($user, 'social.articles.publish');
    }

    public function approve(Authenticatable $user, Model $article): bool
    {
        return self::check($user, 'social.articles.approve');
    }

    public function submit(Authenticatable $user, Model $article): bool
    {
        return self::check($user, 'social.articles.update');
    }

    public function schedule(Authenticatable $user, Model $article): bool
    {
        return self::check($user, 'social.articles.publish');
    }

    public function preview(Authenticatable $user, Model $article): bool
    {
        return self::check($user, 'social.articles.preview');
    }
}
