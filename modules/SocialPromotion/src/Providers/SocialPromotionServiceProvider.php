<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Providers;

use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;

final class SocialPromotionServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'SocialPromotion';
    }

    public function translationNamespace(): string
    {
        return 'social';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('social.channels'),
            ...Permissions::crud('social.posts', ['approve', 'publish']),
            ...Permissions::crud('social.campaigns'),
            ...Permissions::crud('social.clicks'),
        ];
    }
}
