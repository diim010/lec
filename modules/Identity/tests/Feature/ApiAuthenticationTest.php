<?php

use Laravel\Sanctum\Sanctum;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Identity\Domain\Models\User;

it('issues a token whose abilities never exceed the user permissions', function () {
    $user = $this->userWithPermissions(['identity.users.view']);
    $user->update(['password' => 'correct-horse-battery']);

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => $user->email,
        'password' => 'correct-horse-battery',
        'device_name' => 'erp-sync',
        'abilities' => ['identity.users.view', 'identity.users.delete'],
    ])->assertCreated();

    expect($response->json('data.abilities'))->toBe(['identity.users.view']);

    $this->withToken($response->json('data.token'))
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.token.name', 'erp-sync');
});

it('rejects wrong credentials and inactive users', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery', 'is_active' => false]);

    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'correct-horse-battery', 'device_name' => 'x'])
        ->assertUnprocessable();
    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'x'])
        ->assertUnprocessable();
});

it('requires authentication for /me and revokes the current token', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('status', 401);

    $user = $this->superAdmin();
    $token = $user->createToken('t')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/auth/token')->assertNoContent();
    expect($user->tokens()->count())->toBe(0);
});

it('limits a token to its abilities even for a super-admin', function () {
    $admin = $this->superAdmin();
    Sanctum::actingAs($admin, ['identity.users.view']);

    expect(ResourcePolicy::check($admin, 'identity.users.view'))->toBeTrue()
        ->and(ResourcePolicy::check($admin, 'identity.users.delete'))->toBeFalse()
        ->and($admin->can('delete', User::factory()->create()))->toBeFalse();
});
