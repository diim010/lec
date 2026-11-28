<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Services;

use Illuminate\Support\Collection;
use Modules\Core\Authorization\PermissionRegistry;
use Modules\Core\Authorization\Roles;
use Modules\Identity\Domain\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Privilege rules for identity management. Two invariants:
 *  1. Nobody can grant (to a role, a user or a token) a permission they do not hold.
 *  2. Nobody can act on a user who outranks them (holds a permission they lack, or is super-admin).
 * Only a super-admin can create, change or assign the super-admin role.
 */
final class Authority
{
    public function __construct(private readonly PermissionRegistry $registry) {}

    public function isSuperAdmin(?User $user): bool
    {
        return $user !== null && $user->hasRole(Roles::SUPER_ADMIN);
    }

    /**
     * @return Collection<int, string>
     */
    public function grantable(User $actor): Collection
    {
        return $this->isSuperAdmin($actor)
            ? collect($this->registry->all())
            : $actor->getAllPermissions()->pluck('name')->values();
    }

    /**
     * @return Collection<int, string>
     */
    public function effectivePermissions(User $user): Collection
    {
        return $this->isSuperAdmin($user)
            ? collect($this->registry->all())
            : $user->getAllPermissions()->pluck('name')->values();
    }

    public function canManageUser(User $actor, User $target): bool
    {
        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        if ($this->isSuperAdmin($target)) {
            return false;
        }

        // Strictly outrank: the target's permissions must be a proper subset of the actor's,
        // so peers with the same rights cannot reset each other's passwords or roles.
        $targetPermissions = $this->effectivePermissions($target);
        $actorPermissions = $this->grantable($actor);

        return $targetPermissions->diff($actorPermissions)->isEmpty()
            && $actorPermissions->diff($targetPermissions)->isNotEmpty();
    }

    public function canAssignRole(User $actor, Role $role): bool
    {
        if ($role->name === Roles::SUPER_ADMIN) {
            return $this->isSuperAdmin($actor);
        }

        return $role->permissions->pluck('name')->diff($this->grantable($actor))->isEmpty();
    }

    /**
     * @return list<int>
     */
    public function assignableRoleIds(User $actor): array
    {
        return Role::query()->with('permissions')->get()
            ->filter(fn (Role $role): bool => $this->canAssignRole($actor, $role))
            ->modelKeys();
    }

    /**
     * A role can be edited only if it grants nothing the actor lacks and every other holder
     * of the role is someone the actor outranks (editing a shared role changes their rights too).
     */
    public function canEditRole(User $actor, Role $role): bool
    {
        if ($role->name === Roles::SUPER_ADMIN) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        if (! $this->canAssignRole($actor, $role)) {
            return false;
        }

        return User::role($role)->whereKeyNot($actor->getKey())->get()
            ->every(fn (User $holder): bool => $this->canManageUser($actor, $holder));
    }

    /**
     * Applies a requested permission set to a role without escalating: only permissions the
     * actor may grant are changed; others (incl. those of disabled modules) are preserved.
     *
     * @param  iterable<string>  $requested
     * @return list<string>
     */
    public function mergeRolePermissions(User $actor, Role $role, iterable $requested): array
    {
        $managed = collect($this->registry->all())->intersect($this->grantable($actor));
        $existing = $role->permissions->pluck('name');

        return $existing->diff($managed)
            ->merge(collect($requested)->intersect($managed))
            ->unique()->sort()->values()->all();
    }

    /**
     * Token abilities an actor may issue for an owner: owner's permissions ∩ actor's grantable.
     *
     * @return list<string>
     */
    public function issuableAbilities(User $actor, User $owner): array
    {
        return $this->effectivePermissions($owner)->intersect($this->grantable($actor))->values()->all();
    }

    public function canIssueTokenFor(User $actor, User $owner): bool
    {
        return $actor->is($owner) || $this->isSuperAdmin($actor);
    }

    public function canRevokeTokenOf(User $actor, User $owner): bool
    {
        return $actor->is($owner) || $this->canManageUser($actor, $owner);
    }

    /**
     * Impersonation is a privileged read-only support mode: only a super-admin may enter it,
     * and only exactly one active, non-deleted partner user can be the target. Eligible roles
     * come from the impersonation panel config; the Domain layer must not import Application classes.
     */
    public function canImpersonate(User $actor, User $target): bool
    {
        if (! $this->isSuperAdmin($actor) || ! $target->is_active || $target->isSoftDeleted() || $this->isSuperAdmin($target)) {
            return false;
        }

        /** @var array<string, array{role: string, path: string}> $panels */
        $panels = config('identity.impersonation.panels', []);
        $partnerRoles = array_column($panels, 'role');

        return $target->roles->pluck('name')
            ->filter(static fn (string $role): bool => in_array($role, $partnerRoles, true))
            ->count() === 1;
    }
}
