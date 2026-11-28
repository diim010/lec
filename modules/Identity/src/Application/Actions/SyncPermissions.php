<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Authorization\PermissionRegistry;
use Modules\Core\Authorization\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Upserts permissions declared by enabled modules and ensures the super-admin role.
 * Idempotent; run on every deploy (php artisan permissions:sync).
 */
final class SyncPermissions extends Action
{
    public function __construct(private readonly PermissionRegistry $registry) {}

    /**
     * @return array{created: int, total: int}
     */
    public function handle(string $guard = 'web'): array
    {
        $created = 0;

        foreach ($this->registry->all() as $name) {
            $permission = Permission::findOrCreate($name, $guard);
            $created += (int) $permission->wasRecentlyCreated;
        }

        Role::findOrCreate(Roles::SUPER_ADMIN, $guard);

        // Partner roles carry no permissions: they only select the Filament panel a
        // super-admin may impersonate into. The list follows the panel config so adding
        // a partner panel needs no second code change here.
        /** @var array<string, array{role: string, path: string}> $panels */
        $panels = config('identity.impersonation.panels', []);

        foreach (array_column($panels, 'role') as $partnerRole) {
            Role::findOrCreate($partnerRole, $guard);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['created' => $created, 'total' => count($this->registry->all())];
    }
}
