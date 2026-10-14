<?php

use Laravel\Sanctum\Sanctum;
use Modules\Customer\Application\Actions\AnonymizeCustomer;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->retail = CustomerGroup::factory()->default()->create(['code' => 'retail']);
    $this->wholesale = CustomerGroup::factory()->b2b()->create(['code' => 'wholesale']);
});

it('requires authentication and the matching ability', function () {
    $this->getJson('/api/v1/admin/customers')->assertUnauthorized();

    Sanctum::actingAs($this->superAdmin(), ['customer.groups.view']);
    $this->getJson('/api/v1/admin/customers')->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->postJson('/api/v1/admin/customers', [])->assertForbidden();
});

it('lists customers with filters, search, sorting and includes', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view', 'customer.addresses.view']);

    $anna = Customer::factory()->create(['email' => 'anna@example.test', 'first_name' => 'Anna', 'last_name' => 'Smirnova', 'group_id' => $this->retail->id]);
    $acme = Customer::factory()->business()->create(['email' => 'buyer@acme.test', 'first_name' => 'Bob', 'last_name' => 'Acme', 'group_id' => $this->wholesale->id, 'phone' => '+4915112345678']);
    $off = Customer::factory()->inactive()->create(['email' => 'zed.off@example.test', 'group_id' => $this->retail->id]);
    $gone = Customer::factory()->create(['email' => 'zed.gone@example.test']);
    AnonymizeCustomer::make()->handle($gone);
    Address::factory()->for($anna)->create();

    $ids = fn (string $query) => collect($this->getJson("/api/v1/admin/customers?{$query}")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('filter[type]=business'))->toBe([$acme->public_id])
        ->and($ids('filter[email]=ANNA@example.test'))->toBe([$anna->public_id])
        ->and($ids('filter[group]=wholesale'))->toBe([$acme->public_id])
        ->and($ids('filter[group]='.$this->wholesale->public_id))->toBe([$acme->public_id])
        ->and($ids('filter[status]=inactive'))->toBe([$off->public_id])
        ->and($ids('filter[status]=anonymized'))->toBe([$gone->public_id])
        ->and($ids('filter[search]=smirn'))->toBe([$anna->public_id])
        ->and($ids('filter[search]=4915112'))->toBe([$acme->public_id])
        ->and($ids('filter[status]=bogus'))->toBe([]);

    $this->getJson('/api/v1/admin/customers?filter[email]=anna@example.test&include=addresses,group')
        ->assertOk()
        ->assertJsonCount(1, 'data.0.addresses')
        ->assertJsonPath('data.0.group.code', 'retail')
        ->assertJsonPath('data.0.status', 'active');

    expect($this->getJson('/api/v1/admin/customers?sort=email')->json('data.0.email'))->toBe('anna@example.test');
    $this->getJson('/api/v1/admin/customers?include=orders')->assertStatus(400);
});

it('creates a customer with addresses and validates the payload', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.create']);

    $this->postJson('/api/v1/admin/customers', [
        'type' => 'robot', 'email' => 'not-an-email', 'first_name' => '', 'phone' => '12345', 'currency' => 'XXX',
        'addresses' => [['country_code' => 'ZZ']],
    ])->assertUnprocessable()->assertJsonStructure(['errors' => ['type', 'email', 'first_name', 'last_name', 'phone', 'currency', 'addresses.0.country_code', 'addresses.0.line1', 'addresses.0.city']]);

    $this->postJson('/api/v1/admin/customers', [
        'type' => 'person', 'email' => 'Olga@Example.test', 'first_name' => 'Olga', 'last_name' => 'Ivanova',
        'phone' => '+79161234567', 'accepts_marketing' => true, 'group' => $this->wholesale->public_id,
        'addresses' => [['country_code' => 'RU', 'city' => 'Moscow', 'line1' => 'Tverskaya 1', 'postcode' => '101000']],
    ])->assertCreated()
        ->assertJsonPath('data.email', 'olga@example.test')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.accepts_marketing', true);

    $customer = Customer::query()->where('email', 'olga@example.test')->sole();
    expect($customer->group_id)->toBe($this->wholesale->id)
        ->and($customer->marketing_consent_at)->not->toBeNull()
        ->and($customer->addresses)->toHaveCount(1)
        ->and($customer->addresses->first()->is_default_billing)->toBeTrue();

    $this->postJson('/api/v1/admin/customers', ['type' => 'person', 'email' => 'OLGA@example.test', 'first_name' => 'X', 'last_name' => 'Y'])
        ->assertUnprocessable()->assertJsonStructure(['errors' => ['email']]);
});

it('ignores unknown and protected attributes (mass assignment)', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.create']);

    $this->postJson('/api/v1/admin/customers', [
        'type' => 'person', 'email' => 'x@example.test', 'first_name' => 'X', 'last_name' => 'Y',
        'anonymized_at' => now()->toIso8601String(), 'marketing_consent_at' => '2001-01-01', 'user_id' => 1, 'id' => 999,
    ])->assertCreated();

    $customer = Customer::query()->where('email', 'x@example.test')->sole();
    expect($customer->anonymized_at)->toBeNull()->and($customer->marketing_consent_at)->toBeNull()->and($customer->user_id)->toBeNull()->and($customer->id)->not->toBe(999);
});

it('shows, updates, and soft-deletes a customer addressed by public id', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view', 'customer.customers.update', 'customer.customers.delete']);
    $customer = Customer::factory()->create(['email' => 'old@example.test']);

    $this->getJson("/api/v1/admin/customers/{$customer->public_id}")->assertOk()->assertJsonPath('data.email', 'old@example.test');
    $this->getJson("/api/v1/admin/customers/{$customer->id}")->assertNotFound();

    $this->patchJson("/api/v1/admin/customers/{$customer->public_id}", ['email' => 'new@example.test', 'group' => $this->wholesale->public_id])
        ->assertOk()->assertJsonPath('data.email', 'new@example.test');
    expect($customer->fresh()->group_id)->toBe($this->wholesale->id);

    $this->deleteJson("/api/v1/admin/customers/{$customer->public_id}")->assertNoContent();
    expect(Customer::withTrashed()->find($customer->id)?->trashed())->toBeTrue();
});

it('forbids updating an anonymized customer', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.update']);
    $customer = Customer::factory()->create();
    AnonymizeCustomer::make()->handle($customer);

    $this->patchJson("/api/v1/admin/customers/{$customer->public_id}", ['first_name' => 'Again'])->assertForbidden();
});

it('anonymizes only with explicit confirmation and the anonymize ability', function () {
    $customer = Customer::factory()->create(['email' => 'erase@example.test']);

    Sanctum::actingAs($this->superAdmin(), ['customer.customers.update']);
    $this->postJson("/api/v1/admin/customers/{$customer->public_id}/anonymize", ['confirm' => true])->assertForbidden();

    Sanctum::actingAs($this->superAdmin(), ['customer.customers.anonymize']);
    $this->postJson("/api/v1/admin/customers/{$customer->public_id}/anonymize")->assertUnprocessable();
    $this->postJson("/api/v1/admin/customers/{$customer->public_id}/anonymize", ['confirm' => false])->assertUnprocessable();
    $this->postJson("/api/v1/admin/customers/{$customer->public_id}/anonymize", ['confirm' => true])
        ->assertOk()->assertJsonPath('data.status', 'anonymized')->assertJsonPath('data.first_name', 'Anonymized');

    expect($customer->fresh()->email)->not->toBe('erase@example.test');
});

it('exports personal data with the export ability', function () {
    $customer = Customer::factory()->create(['email' => 'me@example.test']);
    Address::factory()->for($customer)->create(['city' => 'Berlin', 'country_code' => 'DE']);

    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view']);
    $this->getJson("/api/v1/admin/customers/{$customer->public_id}/export")->assertForbidden();

    Sanctum::actingAs($this->superAdmin(), ['customer.customers.export']);
    $this->getJson("/api/v1/admin/customers/{$customer->public_id}/export")
        ->assertOk()->assertJsonPath('data.email', 'me@example.test')->assertJsonPath('data.addresses.0.city', 'Berlin');
});

it('manages nested addresses and never exposes another customer\'s address', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view', 'customer.addresses.view', 'customer.addresses.create', 'customer.addresses.update', 'customer.addresses.delete']);
    $mine = Customer::factory()->create();
    $other = Customer::factory()->create();
    $foreign = Address::factory()->for($other)->create();

    $this->postJson("/api/v1/admin/customers/{$mine->public_id}/addresses", ['country_code' => 'ZZ'])->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['country_code', 'line1', 'city']]);

    $created = $this->postJson("/api/v1/admin/customers/{$mine->public_id}/addresses", [
        'label' => 'Office', 'country_code' => 'DE', 'city' => 'Berlin', 'line1' => 'Invalidenstr. 43', 'phone' => '+4915112345678',
    ])->assertCreated()->assertJsonPath('data.is_default_billing', true)->json('data.id');

    $second = $this->postJson("/api/v1/admin/customers/{$mine->public_id}/addresses", [
        'country_code' => 'FR', 'city' => 'Paris', 'line1' => 'Rue de Rivoli 1', 'is_default_billing' => true,
    ])->assertCreated()->json('data.id');

    $this->getJson("/api/v1/admin/customers/{$mine->public_id}/addresses")->assertOk()->assertJsonCount(2, 'data');
    expect(Address::query()->where('public_id', $created)->value('is_default_billing'))->toBeFalse();

    $this->patchJson("/api/v1/admin/customers/{$mine->public_id}/addresses/{$second}", ['city' => 'Lyon'])->assertOk()->assertJsonPath('data.city', 'Lyon');

    foreach (['getJson', 'patchJson', 'deleteJson'] as $method) {
        $this->{$method}("/api/v1/admin/customers/{$mine->public_id}/addresses/{$foreign->public_id}")->assertNotFound();
    }
    expect($foreign->fresh())->not->toBeNull();

    $this->deleteJson("/api/v1/admin/customers/{$mine->public_id}/addresses/{$second}")->assertNoContent();
    expect(Address::query()->where('public_id', $created)->value('is_default_billing'))->toBeTrue();
});

it('manages customer groups and protects the default and in-use groups', function () {
    Sanctum::actingAs($this->superAdmin(), ['customer.groups.view', 'customer.groups.create', 'customer.groups.update', 'customer.groups.delete']);

    $this->getJson('/api/v1/admin/customer-groups')->assertOk()->assertJsonCount(2, 'data');

    $vip = $this->postJson('/api/v1/admin/customer-groups', ['code' => 'vip', 'name' => ['ru' => 'VIP', 'en' => 'VIP']])
        ->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');
    $this->postJson('/api/v1/admin/customer-groups', ['code' => 'vip', 'name' => ['en' => 'Dup']])->assertUnprocessable();

    $this->patchJson("/api/v1/admin/customer-groups/{$vip}", ['is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
    expect($this->retail->fresh()->is_default)->toBeFalse();

    $this->deleteJson("/api/v1/admin/customer-groups/{$vip}")->assertForbidden();

    Customer::factory()->create(['group_id' => $this->wholesale->id]);
    $this->deleteJson("/api/v1/admin/customer-groups/{$this->wholesale->public_id}")->assertConflict()->assertJsonPath('code', 'group_in_use');
    $this->deleteJson("/api/v1/admin/customer-groups/{$this->retail->public_id}")->assertNoContent();
});

it('enforces the address permission on ?include=addresses and on the nested list', function (array $abilities, int $includeStatus, int $nestedStatus) {
    $customer = Customer::factory()->create();
    Address::factory()->for($customer)->create();
    Sanctum::actingAs($this->superAdmin(), $abilities);

    $this->getJson("/api/v1/admin/customers/{$customer->public_id}?include=addresses")->assertStatus($includeStatus);
    $this->getJson('/api/v1/admin/customers?include=addresses')->assertStatus($includeStatus);
    $this->getJson("/api/v1/admin/customers/{$customer->public_id}/addresses")->assertStatus($nestedStatus);
    $this->getJson("/api/v1/admin/customers/{$customer->public_id}/addresses/".$customer->addresses()->value('public_id'))->assertStatus($nestedStatus);
})->with([
    'customers.view only' => [['customer.customers.view'], 403, 403],
    'addresses.view only' => [['customer.addresses.view'], 403, 403],
    'both' => [['customer.customers.view', 'customer.addresses.view'], 200, 200],
]);

it('serves the customer without addresses when the include is not requested', function () {
    $customer = Customer::factory()->create();
    Address::factory()->for($customer)->create();
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.view']);

    $this->getJson("/api/v1/admin/customers/{$customer->public_id}")->assertOk()->assertJsonMissingPath('data.addresses');
    $this->getJson("/api/v1/admin/customers/{$customer->public_id}?include=group")->assertOk();
});

it('anonymizes and exports soft-deleted customers through the API', function () {
    $customer = Customer::factory()->create(['email' => 'del@example.test', 'notes' => 'free text']);
    Address::factory()->for($customer)->create();
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.delete', 'customer.customers.export', 'customer.customers.anonymize']);

    $this->deleteJson("/api/v1/admin/customers/{$customer->public_id}")->assertNoContent();

    $this->getJson("/api/v1/admin/customers/{$customer->public_id}/export")
        ->assertOk()->assertJsonPath('data.email', 'del@example.test')->assertJsonPath('data.notes', 'free text');

    $this->postJson("/api/v1/admin/customers/{$customer->public_id}/anonymize", ['confirm' => true])->assertOk()->assertJsonPath('data.status', 'anonymized');
    expect(Customer::withTrashed()->find($customer->id))->email->toBe("anonymized-{$customer->id}@anonymized.invalid");
});

it('answers 409 when restoring a customer whose email is now used by an active one', function () {
    $old = Customer::factory()->create(['email' => 'same@example.test']);
    $old->delete();
    Customer::factory()->create(['email' => 'same@example.test']);
    Sanctum::actingAs($this->superAdmin(), ['customer.customers.delete']);

    $this->postJson("/api/v1/admin/customers/{$old->public_id}/restore")->assertStatus(409)->assertJsonPath('code', 'customer_email_taken');
    expect($old->fresh()->trashed())->toBeTrue();

    Customer::query()->where('email', 'same@example.test')->delete();
    $this->postJson("/api/v1/admin/customers/{$old->public_id}/restore")->assertOk();
    expect(Customer::query()->find($old->id))->not->toBeNull();
});
