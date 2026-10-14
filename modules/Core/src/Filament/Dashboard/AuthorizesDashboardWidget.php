<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard;

use Modules\Core\Authorization\ResourcePolicy;

/**
 * Dashboard widgets are shown per role through the "dashboard.widget.<key>" permission
 * (docs/ux/admin-ia.md §4). The declaring module lists it in permissions() via
 * Permissions::dashboardWidget().
 */
trait AuthorizesDashboardWidget
{
    abstract public static function dashboardKey(): string;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ResourcePolicy::check($user, DashboardWidgets::permission(static::dashboardKey()));
    }
}
