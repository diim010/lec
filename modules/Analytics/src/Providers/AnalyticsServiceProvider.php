<?php

declare(strict_types=1);

namespace Modules\Analytics\Providers;

use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;

final class AnalyticsServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Analytics';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('analytics.metrics'),
            ...Permissions::crud('analytics.reports', ['export']),
        ];
    }
}
