<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard;

/**
 * Permission names for dashboard widgets: "dashboard.widget.<key>".
 */
final class DashboardWidgets
{
    public static function permission(string $key): string
    {
        return "dashboard.widget.{$key}";
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function permissions(array $keys): array
    {
        return array_map(self::permission(...), $keys);
    }
}
