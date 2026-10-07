<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Filament\Resources\Activities\Pages\ListActivities;
use Modules\Identity\Filament\Resources\Roles\Pages\CreateRole;
use Modules\Identity\Filament\Resources\Roles\Pages\EditRole;
use Modules\Identity\Filament\Resources\Roles\Pages\ListRoles;
use Modules\Identity\Filament\Resources\Users\Pages\CreateUser;
use Modules\Identity\Filament\Resources\Users\Pages\EditUser;
use Modules\Identity\Filament\Resources\Users\Pages\ListUsers;
use Modules\Identity\Filament\Resources\Users\Pages\ViewUser;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

it('denies the panel to users without a role and allows a super-admin', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    $this->actingAs($this->superAdmin())->get('/admin')->assertOk();
});

it('renders every Identity page for a super-admin', function () {
    $admin = $this->actingAs($this->superAdmin());
    $user = User::factory()->create();

    Livewire::test(ListUsers::class)->assertOk()->assertCanSeeTableRecords([$user]);
    Livewire::test(CreateUser::class)->assertOk();
    Livewire::test(ViewUser::class, ['record' => $user->public_id])->assertOk();
    Livewire::test(EditUser::class, ['record' => $user->public_id])->assertOk();
    Livewire::test(ListRoles::class)->assertOk();
    Livewire::test(CreateRole::class)->assertOk();
    Livewire::test(ListActivities::class)->assertOk();
});

it('creates a user with roles and a hashed password', function () {
    $this->actingAs($this->superAdmin());
    $role = Role::findOrCreate('order-manager', 'web');

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Olga Manager',
            'email' => 'olga@example.test',
            'password' => 'a-very-long-password',
            'password_confirmation' => 'a-very-long-password',
            'is_active' => true,
            'roles' => [$role->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'olga@example.test')->firstOrFail();
    expect($user->hasRole('order-manager'))->toBeTrue()
        ->and(Hash::check('a-very-long-password', $user->password))->toBeTrue();
});

it('saves the per-module permission matrix on a role', function () {
    $this->actingAs($this->superAdmin());

    Livewire::test(CreateRole::class)
        ->fillForm([
            'name' => 'auditor',
            'permission_matrix' => ['Identity' => ['identity.activity.view', 'identity.users.view']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $role = Role::findByName('auditor', 'web');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['identity.activity.view', 'identity.users.view']);

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->assertFormSet(['permission_matrix.Identity' => ['identity.activity.view', 'identity.users.view']]);
});

it('hides user management from a role without identity permissions', function () {
    $user = $this->userWithPermissions(['identity.activity.view']);

    $this->actingAs($user)->get('/admin/users')->assertForbidden();
    $this->actingAs($user)->get('/admin/activities')->assertOk();
});

it('prevents users from deleting themselves or anyone who outranks them', function () {
    $admin = $this->superAdmin();
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.delete']);
    $clerk = $this->userWithPermissions(['identity.users.view']);

    expect($manager->can('delete', $manager))->toBeFalse()
        ->and($manager->can('delete', $admin))->toBeFalse()
        ->and($manager->can('delete', $clerk))->toBeTrue();
});
