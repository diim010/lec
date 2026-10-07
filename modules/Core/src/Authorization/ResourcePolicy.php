<?php

declare(strict_types=1);

namespace Modules\Core\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Base policy mapping Laravel/Filament abilities onto "<prefix>.<action>" permissions.
 * When the request is authenticated with a Sanctum token, the token must also carry
 * the ability — a token can never exceed its user's rights.
 *
 *   final class ProductPolicy extends ResourcePolicy { protected string $prefix = 'catalog.products'; }
 */
abstract class ResourcePolicy
{
    protected string $prefix;

    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'view');
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->allows($user, 'update');
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->allows($user, 'delete');
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'delete');
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return $this->allows($user, 'delete');
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'delete');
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
        return $this->allows($user, 'create');
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->allows($user, 'update');
    }

    protected function allows(Authenticatable $user, string $action): bool
    {
        return self::check($user, "{$this->prefix}.{$action}");
    }

    public static function check(Authenticatable $user, string $permission): bool
    {
        if (! method_exists($user, 'hasPermissionTo') || ! method_exists($user, 'hasRole')) {
            return false;
        }

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        if ($token !== null && method_exists($token, 'can') && ! $token->can($permission)) {
            return false;
        }

        if ($user->hasRole(Roles::SUPER_ADMIN)) {
            return true;
        }

        try {
            return $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
