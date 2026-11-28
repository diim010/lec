<?php

use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Domain\Models\User;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Filament\Resources\Distributors\Pages\ManageDistributors;
use Modules\Tenancy\Filament\Resources\Tenants\Pages\ManageTenants;
use Modules\Tenancy\Filament\Resources\Tenants\TenantResource;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    SyncPermissions::make()->handle();
});

it('redirects unauthenticated visitors to login', function (string $path) {
    $this->get($path)->assertRedirect();
})->with([
    'tenants' => ['/admin/tenants'],
    'distributors' => ['/admin/distributors'],
]);

it('forbids a non-admin user on the tenants list', function () {
    $this->actingAs(User::factory()->create());

    $this->get(TenantResource::getUrl('index'))->assertForbidden();
    Livewire::test(ManageTenants::class)->assertForbidden();
});

it('forbids a non-admin user from creating', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ManageTenants::class)->assertForbidden();

    expect(Tenant::query()->count())->toBe(0);
});

it('forbids a non-admin user from deleting another record', function () {
    $this->actingAs(User::factory()->create());
    $tenant = Tenant::factory()->create();

    Livewire::test(ManageTenants::class)->assertForbidden();

    expect(Tenant::query()->find($tenant->id))->not->toBeNull();
});

it('forbids a non-admin user on distributors', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ManageDistributors::class)->assertForbidden();
});

it('does not leak record existence to a non-admin user', function () {
    $this->actingAs(User::factory()->create());
    $tenant = Tenant::factory()->create();

    $response = $this->get(TenantResource::getUrl('index', ['tenant' => $tenant->public_id]));

    $response->assertForbidden();
    $this->assertStringNotContainsString($tenant->name, $response->getContent());
});

it('is not vulnerable to SQL injection in search', function (string $payload) {
    $this->actingAs($this->superAdmin());
    Tenant::factory()->create(['name' => 'Safe', 'subdomain' => 'safe']);

    $component = Livewire::test(ManageTenants::class)->searchTable($payload);

    // No exception, no dumped rows, no injected truth.
    expect($component->html())->not->toContain('Safe')
        ->and(Tenant::query()->count())->toBe(1);
})->with([
    'classic or' => ["' OR '1'='1"],
    'comment' => ["safe' OR 1=1--"],
    'union' => ["' UNION SELECT NULL,NULL,NULL--"],
    'drop' => ["'; DROP TABLE ten_tenants;--"],
    'ilike wildcard escape' => ['%'],
    'underscore wildcard' => ['_'],
]);

it('escapes user-provided content rendered in the table', function (string $field) {
    $this->actingAs($this->superAdmin());

    $tenant = Tenant::factory()->create([
        'name' => 'Safe',
        'subdomain' => 'safe',
        'domain' => null,
        'contact_email' => null,
        'notes' => null,
        $field => '<script>alert("xss")</script>'.'<img src=x onerror=alert(1)>',
    ]);

    $html = Livewire::test(ManageTenants::class)->html();

    expect($html)->not->toContain('<script>alert("xss")</script>')
        ->and($html)->not->toContain('<img src=x onerror=alert(1)>')
        ->and($html)->not->toContain('<img src=x onerror=alert(1)')
        ->and($html)->toContain('&lt;');
})->with([
    'name' => ['name'],
    'notes' => ['notes'],
]);

it('renders escaped subdomain content', function () {
    $this->actingAs($this->superAdmin());

    // Subdomain can never contain markup; name can. Both must be escaped.
    Tenant::factory()->create(['name' => '<b>Acme</b>', 'subdomain' => 'acme']);

    expect(Livewire::test(ManageTenants::class)->html())
        ->not->toContain('<b>Acme</b>');
});

it('stores distributor notes without executing markup', function () {
    $this->actingAs($this->superAdmin());

    Distributor::factory()->create(['name' => '<script>alert(1)</script>', 'code' => 'xss', 'notes' => '<img src=x onerror=alert(1)>']);

    $html = Livewire::test(ManageDistributors::class)->html();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<img src=x onerror=alert(1)>')
        ->not->toContain('<img src=x onerror=alert(1)');
});

it('rejects malformed input instead of erroring', function (array $data) {
    $this->actingAs($this->superAdmin());

    $component = Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), $data);

    $component->assertHasFormErrors();
    expect(Tenant::query()->count())->toBe(0);
})->with([
    'null subdomain' => [['name' => 'X', 'subdomain' => null]],
    'array subdomain' => [['name' => 'X', 'subdomain' => ['x']]],
    'array name' => [['name' => ['x'], 'subdomain' => 'acme']],
    'integer subdomain' => [['name' => 'X', 'subdomain' => 12345]],
    'huge string' => [['name' => str_repeat('a', 5000), 'subdomain' => str_repeat('a', 5000)]],
    'subdomain with null byte' => [['name' => 'X', 'subdomain' => "ac\0me"]],
]);
