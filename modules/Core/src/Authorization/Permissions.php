<?php

declare(strict_types=1);

namespace Modules\Core\Authorization;

/**
 * Helpers for the "<module>.<resource>.<action>" permission convention.
 * The same strings are used as Filament policy checks and Sanctum token abilities.
 */
final class Permissions
{
    public const CRUD = ['view', 'create', 'update', 'delete'];

    /**
     * @param  list<string>  $extra  additional domain actions, e.g. ['approve', 'export']
     * @return list<string>
     */
    public static function crud(string $prefix, array $extra = []): array
    {
        return array_map(fn (string $action): string => "{$prefix}.{$action}", [...self::CRUD, ...$extra]);
    }

    /**
     * @return list<string>
     */
    public static function readOnly(string $prefix): array
    {
        return ["{$prefix}.view"];
    }
}
