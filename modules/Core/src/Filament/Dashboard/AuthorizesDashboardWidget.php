<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Authorization\ResourcePolicy;

/**
 * Dashboard widgets are shown per role through the "dashboard.widget.<key>" permission
 * (docs/ux/admin-ia.md §4). The declaring module lists it in permissions() via
 * Permissions::dashboardWidget().
 *
 * Until a widget-specific permission is published, a widget can declare the resource
 * permission that grants the same insight, so a catalog manager sees catalog KPIs without
 * a new permission row.
 */
trait AuthorizesDashboardWidget
{
    abstract public static function dashboardKey(): string;

    /**
     * Fallback permission that grants the widget when "dashboard.widget.<key>" is not defined.
     */
    public static function dashboardPermission(): ?string
    {
        return null;
    }

    public static function canView(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if (ResourcePolicy::check($user, DashboardWidgets::permission(static::dashboardKey()))) {
            return true;
        }

        return self::allowsFallback($user, static::dashboardPermission());
    }

    private static function allowsFallback(Authenticatable $user, ?string $permission): bool
    {
        return $permission !== null && ResourcePolicy::check($user, $permission);
    }
}
