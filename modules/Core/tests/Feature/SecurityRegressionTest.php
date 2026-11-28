<?php

/**
 * Regression tests for the Phase-2 gate findings (docs/qa/phase-2-gate.md, probes P6, P7, P10, H4, M5).
 */

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\CreateWebhookEndpoint;
use Modules\Core\Infrastructure\Webhooks\OutboundUrlGuard;
use Modules\Core\Modules\Exceptions\ModuleDependencyException;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Identity\Domain\Models\User;

it('P6: 404 and 403 problem details do not leak model classes or ids', function () {
    Route::get('/api/v1/_test/users/{user}', fn (User $user) => $user)->middleware('api');
    Route::get('/api/v1/_test/forbidden', fn () => throw new AuthorizationException('secret reason'))->middleware('api');

    $response = $this->getJson('/api/v1/_test/users/01JABCDEFGHJKMNPQRSTVWXYZ0')
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found')
        ->assertJsonPath('title', 'Resource not found.')
        ->assertJsonStructure(['type', 'title', 'status', 'code', 'instance', 'trace_id']);
    expect($response->getContent())->not->toContain('Modules')->not->toContain('No query results');

    $this->getJson('/api/v1/_test/forbidden')->assertForbidden()->assertJsonPath('code', 'forbidden')
        ->assertJsonMissing(['title' => 'secret reason']);
});

it('P7: blocks webhook URLs pointing at private, loopback or metadata addresses', function (string $url) {
    expect(OutboundUrlGuard::check($url))->not->toBeNull();
})->with([
    'http://169.254.169.254/latest/meta-data/',
    'http://127.0.0.1:6379/',
    'http://10.0.0.5/hook',
    'http://[::1]/hook',
    'ftp://example.com/hook',
    'https://user:pass@93.184.216.34/hook',
    'R2-M1 alibaba metadata' => 'http://100.100.100.200/latest/meta-data/',
    'R2-M1 nat64 metadata' => 'http://[64:ff9b::a9fe:a9fe]/',
    'R2-M1 6to4 loopback' => 'http://[2002:7f00:1::]/',
    'R2-M1 ipv4-mapped' => 'http://[::ffff:127.0.0.1]/',
    'R2-M1 benchmarking' => 'http://198.18.0.1/',
    'R2-M1 multicast' => 'http://224.0.0.1/',
]);

it('allows public addresses', function () {
    expect(OutboundUrlGuard::check('https://93.184.216.34/hook'))->toBeNull()
        ->and(OutboundUrlGuard::check('https://[2606:2800:220:1:248:1893:25c8:1946]/hook'))->toBeNull();
});

it('P7b: rejects SSRF targets in the admin form', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->superAdmin());

    Livewire::test(CreateWebhookEndpoint::class)
        ->fillForm(['name' => 'x', 'url' => 'http://169.254.169.254/latest/meta-data/', 'secret' => 's', 'events' => ['*']])
        ->call('create')
        ->assertHasFormErrors(['url']);
});

it('P10: empty shared clusters are not reachable by URL', function () {
    // The cluster must be empty for the probe to mean anything: a signed-in user
    // with no warehouse permissions gets 403, not a redirected or empty shell.
    $this->actingAs($this->userWithPermissions(['identity.users.view']))
        ->get('/admin/warehouse')
        ->assertForbidden();
});

it('H4: API routes are rate limited', function () {
    config(['app.api_rate_limit' => 3]);
    $token = $this->superAdmin()->createToken('t')->plainTextToken;

    foreach (range(1, 3) as $_) {
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    }

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

it('M5: core modules cannot be disabled', function () {
    (new ModuleRegistry(base_path('modules'), '*', ['Identity']))->enabled();
})->throws(ModuleDependencyException::class, 'core module');
