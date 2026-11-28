<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;

final class UserPolicy extends ResourcePolicy
{
    protected string $prefix = 'identity.users';

    public function update(Authenticatable $user, Model $record): bool
    {
        return parent::update($user, $record) && $this->outranksOrSelf($user, $record);
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        // Nobody deletes themselves (prevents locking the installation out).
        return $user->getAuthIdentifier() !== $record->getKey()
            && parent::delete($user, $record)
            && $this->outranks($user, $record);
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return parent::restore($user, $record) && $this->outranks($user, $record);
    }

    public function impersonate(Authenticatable $user, Model $record): bool
    {
        return $user instanceof User
            && $record instanceof User
            && app(Authority::class)->canImpersonate($user, $record);
    }

    private function outranks(Authenticatable $user, Model $record): bool
    {
        return $user instanceof User && $record instanceof User && app(Authority::class)->canManageUser($user, $record);
    }

    private function outranksOrSelf(Authenticatable $user, Model $record): bool
    {
        return $user->getAuthIdentifier() === $record->getKey() || $this->outranks($user, $record);
    }
}
