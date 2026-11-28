<?php

use Filament\Facades\Filament;
use Modules\Core\Authorization\Roles;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Domain\Models\User;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Filament\Resources\Distributors\DistributorResource;
use Modules\Tenancy\Filament\Resources\Tenants\TenantResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('allows every tenant ability for the main administrator', function () {
    $admin = $this->superAdmin();
    $tenant = Tenant::factory()->create();

    expect($admin->can('viewAny', Tenant::class))->toBeTrue()
        ->and($admin->can('view', $tenant))->toBeTrue()
        ->and($admin->can('create', Tenant::class))->toBeTrue()
        ->and($admin->can('update', $tenant))->toBeTrue()
        ->and($admin->can('delete', $tenant))->toBeTrue()
        ->and($admin->can('deleteAny', Tenant::class))->toBeTrue()
        ->and($admin->can('restore', $tenant))->toBeTrue()
        ->and($admin->can('restoreAny', Tenant::class))->toBeTrue()
        ->and($admin->can('replicate', $tenant))->toBeTrue()
        ->and($admin->can('reorder', Tenant::class))->toBeTrue()
        // permanent removal is never allowed, even for the main administrator
        ->and($admin->can('forceDelete', $tenant))->toBeFalse()
        ->and($admin->can('forceDeleteAny', Tenant::class))->toBeFalse();
});

it('allows every distributor ability for the main administrator', function () {
    $admin = $this->superAdmin();
    $distributor = Distributor::factory()->create();

    expect($admin->can('viewAny', Distributor::class))->toBeTrue()
        ->and($admin->can('view', $distributor))->toBeTrue()
        ->and($admin->can('create', Distributor::class))->toBeTrue()
        ->and($admin->can('update', $distributor))->toBeTrue()
        ->and($admin->can('delete', $distributor))->toBeTrue()
        ->and($admin->can('deleteAny', Distributor::class))->toBeTrue()
        ->and($admin->can('restore', $distributor))->toBeTrue()
        ->and($admin->can('forceDelete', $distributor))->toBeFalse()
        ->and($admin->can('forceDeleteAny', Distributor::class))->toBeFalse();
});

it('denies a non-admin user every tenancy ability', function (string $ability, string $model) {
    SyncPermissions::make()->handle();

    $role = Role::findOrCreate('editor-'.uniqid(), 'web');
    $user = tap(User::factory()->create(), fn (User $u) => $u->assignRole($role));

    $record = $model::factory()->create();
    $args = in_array($ability, ['viewAny', 'create', 'deleteAny', 'restoreAny', 'forceDeleteAny', 'reorder'], true) ? [$model] : [$record];

    expect($user->can($ability, ...$args))->toBeFalse();
})->with(fn () => collect([
    'viewAny', 'view', 'create', 'update', 'delete', 'deleteAny',
    'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'replicate', 'reorder',
])->crossJoin([Tenant::class, Distributor::class])
    ->mapWithKeys(fn (array $pair): array => [$pair[0].' '.class_basename($pair[1]) => $pair])
    ->all());

it('denies a user holding unrelated permissions', function () {
    $user = $this->userWithPermissions(['customer.customers.view', 'catalog.products.view']);
    $tenant = Tenant::factory()->create();

    expect($user->can('viewAny', Tenant::class))->toBeFalse()
        ->and($user->can('update', $tenant))->toBeFalse();
});

it('cannot grant access to a non-super-admin even with a matching permission name', function () {
    SyncPermissions::make()->handle();

    // There is no tenancy.* permission; fabricate one to prove the policy ignores it.
    Permission::findOrCreate('tenancy.tenants.view', 'web');
    $role = Role::findOrCreate('tenant-admin-'.uniqid(), 'web');
    $role->givePermissionTo('tenancy.tenants.view');
    $user = tap(User::factory()->create(), fn (User $u) => $u->assignRole($role));

    expect($user->can('viewAny', Tenant::class))->toBeFalse();
});

it('keeps tenancy administration to the super-admin role name', function () {
    expect(Roles::SUPER_ADMIN)->toBe('super-admin');
});

it('hides tenancy navigation from non-admins', function () {
    SyncPermissions::make()->handle();
    Filament::setCurrentPanel('admin');

    $this->actingAs(User::factory()->create());
    expect(TenantResource::canViewAny())->toBeFalse()
        ->and(DistributorResource::canViewAny())->toBeFalse();

    $this->actingAs($this->superAdmin());
    expect(TenantResource::canViewAny())->toBeTrue()
        ->and(DistributorResource::canViewAny())->toBeTrue();
});
