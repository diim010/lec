<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Roles\Pages;

use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use Spatie\Permission\Models\Role;

/**
 * Persists the per-module permission matrix after save. The matrix is stripped
 * from the model data so it never reaches the roles table.
 */
trait SyncsPermissionMatrix
{
    /** @var array<string, list<string>|null> */
    private array $permissionMatrix = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->extractPermissionMatrix($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->extractPermissionMatrix($data);
    }

    protected function afterCreate(): void
    {
        $this->syncPermissionMatrix();
    }

    protected function afterSave(): void
    {
        $this->syncPermissionMatrix();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractPermissionMatrix(array $data): array
    {
        $this->permissionMatrix = $this->form->getRawState()['permission_matrix'] ?? [];
        unset($data['permission_matrix']);

        return $data;
    }

    private function syncPermissionMatrix(): void
    {
        /** @var Role $role */
        $role = $this->getRecord();

        /** @var User $actor */
        $actor = auth()->user();
        $before = $role->permissions->pluck('name')->sort()->values()->all();
        $after = app(Authority::class)->mergeRolePermissions($actor, $role, collect($this->permissionMatrix)->flatten()->filter());

        $role->syncPermissions($after);

        if ($before !== $after) {
            activity('identity')
                ->performedOn($role)
                ->causedBy($actor)
                ->event('permissions_changed')
                ->withProperties(['old' => ['permissions' => $before], 'attributes' => ['permissions' => $after]])
                ->log('Role permissions changed');
        }
    }
}
