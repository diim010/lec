<?php

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Filament\Resources\Tenants\Pages\ManageTenants;
use Modules\Tenancy\Filament\Resources\Tenants\TenantResource;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->superAdmin());
});

it('renders the tenants screen', function () {
    Livewire::test(ManageTenants::class)->assertOk();
    $this->get(TenantResource::getUrl('index'))->assertOk();
});

it('creates a tenant and normalizes the subdomain', function () {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Acme Corp',
            'subdomain' => '  ACME-Corp  ',
            'domain' => 'https://ACME.example/path',
            'contact_email' => 'Admin@ACME.example',
            'is_active' => true,
            'notes' => null,
        ])
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('name', 'Acme Corp')->firstOrFail();

    expect($tenant->subdomain)->toBe('acme-corp')
        ->and($tenant->domain)->toBe('acme.example')
        ->and($tenant->contact_email)->toBe('admin@acme.example')
        ->and($tenant->is_active)->toBeTrue();
});

it('requires name and subdomain', function () {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => '',
            'subdomain' => '',
        ])
        ->assertHasFormErrors(['name' => 'required', 'subdomain' => 'required']);

    expect(Tenant::query()->count())->toBe(0);
});

it('rejects an invalid subdomain format', function (string $subdomain) {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Bad',
            'subdomain' => $subdomain,
        ])
        ->assertHasFormErrors(['subdomain']);

    expect(Tenant::query()->count())->toBe(0);
})->with([
    'leading hyphen' => ['-acme'],
    'trailing hyphen' => ['acme-'],
    'underscore' => ['acme_corp'],
    'space inside' => ['acme corp'],
    'dot' => ['acme.corp'],
    'sql injection' => ["acme' OR '1'='1"],
    'slash' => ['acme/admin'],
    'too long' => [str_repeat('a', 64)],
]);

it('rejects a reserved subdomain', function (string $subdomain) {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Bad',
            'subdomain' => $subdomain,
        ])
        ->assertHasFormErrors(['subdomain' => __('tenancy::validation.subdomain_reserved')]);

    expect(Tenant::query()->count())->toBe(0);
})->with([
    'admin' => ['admin'],
    'www' => ['www'],
    'api' => ['api'],
    'case-insensitive reserved' => ['ADMIN'],
]);

it('rejects a duplicate subdomain case-insensitively', function () {
    Tenant::factory()->create(['subdomain' => 'acme']);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Other',
            'subdomain' => 'ACME',
        ])
        ->assertHasFormErrors(['subdomain' => __('tenancy::validation.unique')]);

    expect(Tenant::query()->count())->toBe(1);
});

it('frees a subdomain after a tenant is deleted', function () {
    $tenant = Tenant::factory()->create(['subdomain' => 'acme']);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(DeleteAction::class)->table($tenant));

    expect(Tenant::query()->count())->toBe(0);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Reused',
            'subdomain' => 'acme',
        ])
        ->assertHasNoFormErrors();

    expect(Tenant::query()->where('name', 'Reused')->where('subdomain', 'acme')->exists())->toBeTrue();
});

it('edits a tenant without colliding with its own subdomain', function () {
    $tenant = Tenant::factory()->create(['subdomain' => 'acme', 'name' => 'Old']);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(EditAction::class)->table($tenant), [
            'name' => 'New Name',
            'subdomain' => 'acme',
        ])
        ->assertHasNoFormErrors();

    expect($tenant->fresh()->name)->toBe('New Name');
});

it('rejects moving a tenant onto another tenants subdomain', function () {
    Tenant::factory()->create(['subdomain' => 'taken']);
    $tenant = Tenant::factory()->create(['subdomain' => 'mine']);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(EditAction::class)->table($tenant), [
            'name' => $tenant->name,
            'subdomain' => 'taken',
        ])
        ->assertHasFormErrors(['subdomain' => __('tenancy::validation.unique')]);

    expect($tenant->fresh()->subdomain)->toBe('mine');
});

it('rejects an invalid custom domain', function (string $domain) {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Bad',
            'subdomain' => 'acme',
            'domain' => $domain,
        ])
        ->assertHasFormErrors(['domain']);
})->with([
    'scheme only host kept but invalid tld?' => ['http://'],
    'with path stripped host still invalid' => ['://'],
    'space' => ['acme .com'],
    'underscore in label' => ['acme_corp.com'],
    'leading hyphen label' => ['-acme.com'],
    'port' => ['acme.com:8080'],
]);

it('rejects a duplicate custom domain case-insensitively', function () {
    Tenant::factory()->create(['subdomain' => 'a', 'domain' => 'acme.example']);

    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Other',
            'subdomain' => 'b',
            'domain' => 'ACME.example',
        ])
        ->assertHasFormErrors(['domain' => __('tenancy::validation.unique')]);
});

it('rejects an invalid contact email', function () {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'X',
            'subdomain' => 'acme',
            'contact_email' => 'not-an-email',
        ])
        ->assertHasFormErrors(['contact_email' => 'email']);
});

it('counts distributors per tenant', function () {
    $tenant = Tenant::factory()->create();
    Distributor::factory()->count(2)->forTenant($tenant)->create();

    Livewire::test(ManageTenants::class)->assertCanSeeTableRecords([$tenant]);
});

it('cannot mass assign protected attributes', function () {
    Livewire::test(ManageTenants::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'X',
            'subdomain' => 'acme',
            'id' => 999,
            'public_id' => '01HACKEDHACKEDHACKEDHACKED0',
        ])
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('subdomain', 'acme')->firstOrFail();

    expect($tenant->id)->not->toBe(999)
        ->and($tenant->public_id)->not->toBe('01HACKEDHACKEDHACKEDHACKED0');
});

it('guards the subdomain invariant outside the form', function (string $subdomain, string $type) {
    expect(fn () => Tenant::factory()->create(['subdomain' => $subdomain]))
        ->toThrow(DomainRuleViolation::class);

    expect(Tenant::query()->count())->toBe(0);
})->with([
    'invalid format' => ['-bad-', 'tenant_invalid_subdomain'],
    'reserved name' => ['admin', 'tenant_reserved_subdomain'],
]);
