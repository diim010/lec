<?php

use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Modules\Customer\Application\Actions\AnonymizeCustomer;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Providers\CustomerServiceProvider;

it('declares CRUD permissions plus anonymize and export for customers', function () {
    $permissions = (new CustomerServiceProvider(app()))->permissions();

    expect($permissions)->toContain(
        'customer.customers.view', 'customer.customers.create', 'customer.customers.update', 'customer.customers.delete',
        'customer.customers.anonymize', 'customer.customers.export',
        'customer.groups.view', 'customer.groups.update', 'customer.addresses.create', 'customer.addresses.delete',
    );
});

it('maps permissions onto abilities', function () {
    $customer = Customer::factory()->create();
    $reader = $this->userWithPermissions(['customer.customers.view']);
    $editor = $this->userWithPermissions(['customer.customers.view', 'customer.customers.update', 'customer.customers.anonymize']);

    expect($reader->can('viewAny', Customer::class))->toBeTrue()
        ->and($reader->can('view', $customer))->toBeTrue()
        ->and($reader->can('update', $customer))->toBeFalse()
        ->and($reader->can('anonymize', $customer))->toBeFalse()
        ->and($reader->can('create', Customer::class))->toBeFalse()
        ->and($reader->can('viewAny', CustomerGroup::class))->toBeFalse()
        ->and($reader->can('viewAny', Address::class))->toBeFalse()
        ->and($editor->can('update', $customer))->toBeTrue()
        ->and($editor->can('anonymize', $customer))->toBeTrue()
        ->and($editor->can('export', $customer))->toBeFalse();
});

it('freezes anonymized customers, even for a super-admin', function () {
    $admin = $this->superAdmin();
    $customer = Customer::factory()->create();

    expect($admin->can('update', $customer))->toBeTrue()->and($admin->can('anonymize', $customer))->toBeTrue();

    AnonymizeCustomer::make()->handle($customer);

    expect($admin->can('update', $customer->fresh()))->toBeFalse()
        ->and($admin->can('anonymize', $customer->fresh()))->toBeFalse()
        ->and($admin->can('view', $customer->fresh()))->toBeTrue();
});

it('never lets the default group be deleted', function () {
    $admin = $this->superAdmin();
    $default = CustomerGroup::factory()->default()->create();
    $other = CustomerGroup::factory()->create();

    expect($admin->can('delete', $default))->toBeFalse()->and($admin->can('delete', $other))->toBeTrue();
});

it('caps a super-admin token at its abilities', function () {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view']);

    expect(Gate::allows('view', $customer))->toBeTrue()->and(Gate::allows('update', $customer))->toBeFalse();
});
