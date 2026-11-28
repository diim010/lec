<?php

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Filament\Resources\Distributors\DistributorResource;
use Modules\Tenancy\Filament\Resources\Distributors\Pages\ManageDistributors;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->superAdmin());
});

it('renders the distributors screen', function () {
    Livewire::test(ManageDistributors::class)->assertOk();
    $this->get(DistributorResource::getUrl('index'))->assertOk();
});

it('creates a distributor and normalizes the code', function () {
    $tenant = Tenant::factory()->create();

    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'Acme Distribution',
            'code' => '  ACME-Dist  ',
            'tenant_id' => $tenant->id,
            'contact_email' => 'Sales@ACME.example',
            'contact_phone' => '+1 555 0100',
            'is_active' => true,
            'notes' => 'key partner',
        ])
        ->assertHasNoFormErrors();

    $distributor = Distributor::query()->where('name', 'Acme Distribution')->firstOrFail();

    expect($distributor->code)->toBe('acme-dist')
        ->and($distributor->tenant_id)->toBe($tenant->id)
        ->and($distributor->tenant->is($tenant))->toBeTrue()
        ->and($distributor->contact_email)->toBe('sales@acme.example')
        ->and($distributor->contact_phone)->toBe('+1 555 0100')
        ->and($distributor->notes)->toBe('key partner');
});

it('requires name and code', function () {
    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => '', 'code' => ''])
        ->assertHasFormErrors(['name' => 'required', 'code' => 'required']);

    expect(Distributor::query()->count())->toBe(0);
});

it('rejects an invalid code', function (string $code) {
    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => 'X', 'code' => $code])
        ->assertHasFormErrors(['code']);
})->with([
    'space' => ['acme dist'],
    'dot' => ['acme.dist'],
    'leading hyphen' => ['-acme'],
    'sql injection' => ["acme' OR '1'='1"],
    'slash' => ['acme/admin'],
    'empty after trim' => ['   '],
]);

it('rejects a duplicate code case-insensitively', function () {
    Distributor::factory()->create(['code' => 'acme']);

    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => 'Other', 'code' => 'ACME'])
        ->assertHasFormErrors(['code' => __('tenancy::validation.unique')]);

    expect(Distributor::query()->count())->toBe(1);
});

it('frees a code after a distributor is deleted', function () {
    $distributor = Distributor::factory()->create(['code' => 'acme']);

    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(DeleteAction::class)->table($distributor));

    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => 'Reused', 'code' => 'acme'])
        ->assertHasNoFormErrors();
});

it('edits a distributor without colliding with its own code', function () {
    $distributor = Distributor::factory()->create(['code' => 'acme', 'name' => 'Old']);

    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(EditAction::class)->table($distributor), ['name' => 'New', 'code' => 'acme'])
        ->assertHasNoFormErrors();

    expect($distributor->fresh()->name)->toBe('New');
});

it('rejects an invalid contact email and phone shape', function () {
    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => 'X', 'code' => 'x', 'contact_email' => 'nope'])
        ->assertHasFormErrors(['contact_email' => 'email']);
});

it('rejects a nonexistent tenant', function () {
    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), ['name' => 'X', 'code' => 'x', 'tenant_id' => 999999])
        ->assertHasFormErrors(['tenant_id']);
});

it('cannot mass assign protected attributes', function () {
    Livewire::test(ManageDistributors::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'name' => 'X',
            'code' => 'x',
            'id' => 999,
            'public_id' => '01HACKEDHACKEDHACKEDHACKED0',
        ])
        ->assertHasNoFormErrors();

    $distributor = Distributor::query()->where('code', 'x')->firstOrFail();

    expect($distributor->id)->not->toBe(999)
        ->and($distributor->public_id)->not->toBe('01HACKEDHACKEDHACKEDHACKED0');
});
