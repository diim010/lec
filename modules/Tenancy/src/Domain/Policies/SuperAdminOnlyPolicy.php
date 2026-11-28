<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\Roles;

/**
 * Tenancy administration is restricted to the main administrator (super-admin role).
 * No separate permission grants access; every ability requires the super-admin role.
 */
abstract class SuperAdminOnlyPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    protected function isSuperAdmin(Authenticatable $user): bool
    {
        return method_exists($user, 'hasRole') && $user->hasRole(Roles::SUPER_ADMIN);
    }
}
