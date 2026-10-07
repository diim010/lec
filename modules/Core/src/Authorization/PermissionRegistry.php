<?php

declare(strict_types=1);

namespace Modules\Core\Authorization;

use Modules\Core\Modules\ModuleRegistry;
use Modules\Core\Modules\ModuleServiceProvider;

/**
 * Collects permissions declared by enabled modules (ModuleServiceProvider::permissions()).
 */
final class PermissionRegistry
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return array<string, list<string>> module name => permissions
     */
    public function grouped(): array
    {
        $grouped = [];

        foreach ($this->modules->enabled() as $module) {
            $provider = app()->getProvider($module->provider);

            if ($provider instanceof ModuleServiceProvider && ($permissions = $provider->permissions()) !== []) {
                $grouped[$module->name] = array_values(array_unique($permissions));
            }
        }

        return $grouped;
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return array_values(array_merge(...array_values($this->grouped()) ?: [[]]));
    }
}
