<?php

/**
 * Regression tests for the Phase-2 gate findings (docs/qa/phase-2-gate.md, probes P1–P5).
 */

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Identity\Application\Actions\DeactivateUsers;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Filament\Resources\Roles\Pages\EditRole;
use Modules\Identity\Filament\Resources\Users\Pages\EditUser;
use Modules\Identity\Filament\Resources\Users\Pages\ListUsers;
use Modules\Identity\Filament\Resources\Users\RelationManagers\TokensRelationManager;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('P1: revokes API access when a user is deactivated', function () {
    $user = $this->userWithPermissions(['identity.users.view']);
    $token = $user->createToken('t')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

    $user->update(['is_active' => false]);
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0);
});

it('P1b: rejects a still-existing token of an inactive user', function () {
    $user = $this->userWithPermissions(['identity.users.view']);
    $token = $user->createToken('t')->plainTextToken;
    User::query()->whereKey($user->id)->update(['is_active' => false]); // bypasses model events

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('P2: a super-admin cannot delete themselves', function () {
    $admin = $this->superAdmin();

    expect($admin->can('delete', $admin))->toBeFalse()
        ->and($admin->can('delete', Role::findByName('super-admin', 'web')))->toBeFalse();
});

it('P3: token issuing is limited to yourself and to abilities you hold', function () {
    $admin = $this->superAdmin();
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.update', 'identity.tokens.view', 'identity.tokens.create']);
    $this->actingAs($manager);

    Livewire::test(TokensRelationManager::class, ['ownerRecord' => $admin, 'pageClass' => EditUser::class])
        ->assertActionHidden(TestAction::make('issue')->table());

    $own = Livewire::test(TokensRelationManager::class, ['ownerRecord' => $manager, 'pageClass' => EditUser::class]);
    $own->callAction(TestAction::make('issue')->table(), ['name' => 'mine', 'expires_at' => now()->addMonth()->toDateString(), 'abilities' => ['identity.users.view', 'core.webhooks.delete']])
        ->assertHasActionErrors(['abilities.1']);
    expect($manager->tokens()->count())->toBe(0);

    Livewire::test(TokensRelationManager::class, ['ownerRecord' => $manager, 'pageClass' => EditUser::class])
        ->callAction(TestAction::make('issue')->table(), ['name' => 'mine', 'expires_at' => now()->addMonth()->toDateString(), 'abilities' => ['identity.users.view']])
        ->assertHasNoActionErrors();

    expect($admin->tokens()->count())->toBe(0)
        ->and($manager->tokens()->sole()->abilities)->toBe(['identity.users.view']);
});

it('P4: a non-admin cannot edit, demote or reset the password of a super-admin', function () {
    $admin = $this->superAdmin();
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.update']);

    expect($manager->can('update', $admin))->toBeFalse();
    $this->actingAs($manager)->get("/admin/users/{$admin->public_id}/edit")->assertForbidden();
    expect($admin->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('P4b: a user cannot be given a role with permissions the editor lacks', function () {
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.update']);
    $target = $this->userWithPermissions(['identity.users.view']);
    $powerful = Role::findOrCreate('powerful', 'web');
    $powerful->givePermissionTo(['identity.roles.update', 'identity.users.delete']);
    $this->actingAs($manager);

    Livewire::test(EditUser::class, ['record' => $target->public_id])
        ->fillForm(['roles' => [$powerful->id]])
        ->call('save')
        ->assertHasFormErrors(['roles']);

    expect($target->fresh()->hasRole('powerful'))->toBeFalse();
});

it('P5: role editors cannot grant permissions they do not hold, and other grants survive', function () {
    $editor = $this->userWithPermissions(['identity.roles.view', 'identity.roles.update']);
    $role = $editor->roles->sole();
    $other = Role::findOrCreate('auditor', 'web');
    $other->givePermissionTo(['identity.activity.view']);
    $this->actingAs($editor);

    // Escalation attempt on own role.
    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['permission_matrix' => ['Identity' => ['identity.roles.view', 'identity.roles.update', 'identity.users.delete', 'identity.tokens.create']]])
        ->call('save');

    expect($editor->fresh()->hasPermissionTo('identity.users.delete'))->toBeFalse()
        ->and($editor->fresh()->hasPermissionTo('identity.tokens.create'))->toBeFalse();

    // Editing a role holding a permission the editor lacks is forbidden.
    expect($editor->can('update', $other))->toBeFalse();
});

it('logs role permission changes to the audit trail', function () {
    $this->actingAs($this->superAdmin());
    $role = Role::findOrCreate('ops', 'web');

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['permission_matrix' => ['Identity' => ['identity.users.view']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Activity::query()->where('event', 'permissions_changed')->exists())->toBeTrue();
});

it('R2-H1: bulk deactivation skips users the actor cannot update', function () {
    $admin = $this->superAdmin();
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.update', 'identity.users.delete']);
    $clerk = $this->userWithPermissions(['identity.users.view']);
    $this->actingAs($manager);

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('deactivate', [$admin, $clerk, $manager]);

    expect($admin->fresh()->is_active)->toBeTrue()
        ->and($manager->fresh()->is_active)->toBeTrue()
        ->and($clerk->fresh()->is_active)->toBeFalse();

    // Defence in depth: the Action itself refuses too.
    expect(DeactivateUsers::make()->handle($manager, [$admin]))->toBe(0);
});

it('R2-M4: bulk restore skips users the actor cannot manage', function () {
    $admin = $this->superAdmin();
    $admin->delete();
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.delete']);
    $this->actingAs($manager);

    Livewire::test(ListUsers::class)
        ->filterTable('trashed', true)
        ->callTableBulkAction('restore', [$admin]);

    expect(User::withTrashed()->find($admin->id)->trashed())->toBeTrue();
});

it('R2-M5: peers with identical rights cannot manage each other', function () {
    $a = $this->userWithPermissions(['identity.users.view', 'identity.users.update']);
    $b = User::factory()->create();
    $b->assignRole($a->roles->sole());

    expect($a->can('update', $b))->toBeFalse()
        ->and($a->can('update', $a))->toBeTrue();
});

it('R2-M3: a shared role cannot be edited if a holder outranks the editor', function () {
    $editor = $this->userWithPermissions(['identity.roles.view', 'identity.roles.update', 'identity.users.view']);
    $shared = Role::findOrCreate('viewers', 'web');
    $shared->givePermissionTo(['identity.users.view']);

    $boss = $this->userWithPermissions(['identity.roles.view', 'identity.roles.update', 'identity.users.view', 'identity.users.delete']);
    $boss->assignRole($shared);

    expect($editor->can('update', $shared))->toBeFalse();
});

it('token revocation is limited to own tokens or users you outrank', function () {
    $admin = $this->superAdmin();
    $admin->createToken('admin-token');
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.tokens.view', 'identity.tokens.delete']);
    $this->actingAs($manager);

    Livewire::test(TokensRelationManager::class, ['ownerRecord' => $admin, 'pageClass' => EditUser::class])
        ->assertActionHidden(TestAction::make('delete')->table($admin->tokens()->first()));
});
