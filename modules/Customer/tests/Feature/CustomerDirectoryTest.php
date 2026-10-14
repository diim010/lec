<?php

use Modules\Core\Domain\Address\Address as AddressSnapshot;
use Modules\Customer\Domain\Contracts\CustomerDirectory;
use Modules\Customer\Domain\Contracts\CustomerGroupDirectory;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;

it('finds customers by id, public id, email and user id with their default addresses', function () {
    $group = CustomerGroup::factory()->b2b()->create();
    $customer = Customer::factory()->business()->for($group, 'group')->create([
        'email' => 'Buyer@Example.test', 'user_id' => 7, 'tax_id' => '7701234567', 'currency' => 'RUB', 'locale' => 'ru',
    ]);
    Address::factory()->for($customer)->defaultBilling()->create(['country_code' => 'DE', 'city' => 'Berlin', 'line1' => 'Invalidenstr. 43']);
    Address::factory()->for($customer)->defaultShipping()->create(['country_code' => 'FR', 'city' => 'Paris']);

    $directory = app(CustomerDirectory::class);

    foreach ([
        $directory->find($customer->id),
        $directory->findByPublicId($customer->public_id),
        $directory->findByEmail('  buyer@example.TEST'),
        $directory->findByUserId(7),
    ] as $data) {
        expect($data)->not->toBeNull()
            ->and($data->id)->toBe($customer->id)
            ->and($data->type)->toBe(CustomerType::Business)
            ->and($data->groupId)->toBe($group->id)
            ->and($data->taxId)->toBe('7701234567')
            ->and($data->isBusiness())->toBeTrue()
            ->and($data->defaultBillingAddress)->toBeInstanceOf(AddressSnapshot::class)
            ->and($data->defaultBillingAddress->countryCode)->toBe('DE')
            ->and($data->defaultShippingAddress->countryCode)->toBe('FR');
    }
});

it('returns null for unknown or soft-deleted customers', function () {
    $customer = Customer::factory()->create();
    $directory = app(CustomerDirectory::class);

    expect($directory->find(999999))->toBeNull()->and($directory->findByEmail('nobody@example.test'))->toBeNull();

    $customer->delete();
    expect($directory->find($customer->id))->toBeNull();
});

it('lists addresses and resolves a default address by type', function () {
    $customer = Customer::factory()->create();
    Address::factory()->for($customer)->defaultShipping()->create(['country_code' => 'NL']);
    Address::factory()->for($customer)->create(['country_code' => 'PL']);

    $directory = app(CustomerDirectory::class);

    expect($directory->addresses($customer->id))->toHaveCount(2)
        ->and($directory->defaultAddress($customer->id, AddressType::Shipping)?->countryCode)->toBe('NL')
        ->and($directory->defaultAddress($customer->id, AddressType::Billing))->toBeNull();
});

it('exposes the default customer group', function () {
    CustomerGroup::factory()->create();
    $default = CustomerGroup::factory()->default()->create(['name' => ['en' => 'Retail', 'ru' => 'Розница']]);

    $groups = app(CustomerGroupDirectory::class);

    expect($groups->default()->id)->toBe($default->id)
        ->and($groups->default()->name)->toBe(app()->getLocale() === 'ru' ? 'Розница' : 'Retail')
        ->and($groups->find($default->id)?->isDefault)->toBeTrue()
        ->and($groups->find(999999))->toBeNull();
});
