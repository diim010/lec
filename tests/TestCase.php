<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\Core\Authorization\Roles;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Domain\Models\User;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function superAdmin(): User
    {
        SyncPermissions::make()->handle();

        return tap(User::factory()->create(), fn (User $u) => $u->assignRole(Roles::SUPER_ADMIN));
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function userWithPermissions(array $permissions): User
    {
        SyncPermissions::make()->handle();

        $role = Role::findOrCreate('test-role-'.uniqid(), 'web');
        $role->givePermissionTo($permissions);

        return tap(User::factory()->create(), fn (User $u) => $u->assignRole($role));
    }
}
