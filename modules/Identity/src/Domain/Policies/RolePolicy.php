<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use Spatie\Permission\Models\Role;

final class RolePolicy extends ResourcePolicy
{
    protected string $prefix = 'identity.roles';

    public function update(Authenticatable $user, Model $record): bool
    {
        return parent::update($user, $record) && $this->canEdit($user, $record);
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return parent::delete($user, $record) && $this->canEdit($user, $record);
    }

    private function canEdit(Authenticatable $user, Model $record): bool
    {
        return $user instanceof User && $record instanceof Role && app(Authority::class)->canEditRole($user, $record);
    }
}
