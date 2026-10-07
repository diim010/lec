<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Illuminate\Support\Str;

/**
 * Human label for "catalog.products.view": looks up "<module>::permissions.<resource>"
 * and "core::permissions.actions.<action>", falling back to a headline.
 */
final class PermissionLabel
{
    public static function for(string $permission): string
    {
        $parts = explode('.', $permission);
        $action = array_pop($parts);
        $module = $parts[0] ?? '';
        $resource = implode('.', array_slice($parts, 1));

        $resourceKey = "{$module}::permissions.{$resource}";
        $actionKey = "core::permissions.actions.{$action}";

        $resourceLabel = trans()->has($resourceKey) ? __($resourceKey) : Str::headline($resource);
        $actionLabel = trans()->has($actionKey) ? __($actionKey) : Str::headline($action);

        return "{$resourceLabel}: {$actionLabel}";
    }
}
