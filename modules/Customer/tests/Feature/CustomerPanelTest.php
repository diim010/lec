<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Customer\Database\Seeders\CustomerSeeder;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Filament\Resources\CustomerGroups\Pages\ManageCustomerGroups;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;
use Modules\Customer\Filament\Resources\Customers\Pages\CreateCustomer;
use Modules\Customer\Filament\Resources\Customers\Pages\EditCustomer;
use Modules\Customer\Filament\Resources\Customers\Pages\ListCustomers;
use Modules\Customer\Filament\Resources\Customers\Pages\ViewCustomer;
use Modules\Customer\Filament\Resources\Customers\RelationManagers\AddressesRelationManager;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->seed(CustomerSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('renders the customer screens', function () {
    $customer = Customer::query()->where('email', 'anna.smirnova@example.test')->firstOrFail();
    $business = Customer::query()->where('type', 'business')->firstOrFail();

    Livewire::test(ListCustomers::class)->assertOk()->set('tableRecordsPerPage', 50)->assertCanSeeTableRecords([$customer, $business]);
    Livewire::test(CreateCustomer::class)->assertOk();
    Livewire::test(ViewCustomer::class, ['record' => $customer->public_id])->assertOk()->assertSee($customer->email);
    Livewire::test(EditCustomer::class, ['record' => $business->public_id])->assertOk()->assertFormSet(['tax_id' => $business->tax_id]);
    Livewire::test(ManageCustomerGroups::class)->assertOk();

    $this->get(CustomerResource::getUrl('index'))->assertOk();
});

it('splits the list into all / persons / businesses / marketing consent tabs', function () {
    $persons = Customer::query()->where('type', 'person')->get();
    $businesses = Customer::query()->where('type', 'business')->get();
    $marketing = Customer::query()->where('accepts_marketing', true)->get();

    Livewire::test(ListCustomers::class)->set('tableRecordsPerPage', 50)->set('activeTab', 'persons')
        ->assertCanSeeTableRecords($persons)->assertCanNotSeeTableRecords($businesses);
    Livewire::test(ListCustomers::class)->set('tableRecordsPerPage', 50)->set('activeTab', 'businesses')
        ->assertCanSeeTableRecords($businesses)->assertCanNotSeeTableRecords($persons);
    Livewire::test(ListCustomers::class)->set('tableRecordsPerPage', 50)->set('activeTab', 'marketing')
        ->assertCanSeeTableRecords($marketing)->assertCountTableRecords($marketing->count());
});

it('searches and filters the customer table', function () {
    $wholesale = CustomerGroup::query()->where('code', 'wholesale')->firstOrFail();

    Livewire::test(ListCustomers::class)
        ->searchTable('smirnova')
        ->assertCountTableRecords(1);

    Livewire::test(ListCustomers::class)
        // The directory persists search in the session (IA §3.5), so a fresh component
        // inherits "smirnova" from the instance above — clear it before testing filters.
        ->call('resetTableSearch')
        ->set('tableRecordsPerPage', 50)
        ->filterTable('group_id', [$wholesale->id])
        ->assertCanSeeTableRecords(Customer::query()->where('group_id', $wholesale->id)->get())
        ->assertCanNotSeeTableRecords(Customer::query()->where('group_id', '!=', $wholesale->id)->get());
});

it('finds customers through global search by email, phone and last name', function () {
    foreach (['smirnova', 'anna.smirnova@example', '+79161234501'] as $term) {
        $results = CustomerResource::getGlobalSearchResults($term);
        expect($results)->toHaveCount(1)->and($results->first()->title)->toContain('Смирнова');
    }
});

it('creates a customer with addresses from the panel', function () {
    $group = CustomerGroup::query()->where('code', 'wholesale')->firstOrFail();

    Livewire::test(CreateCustomer::class)
        ->fillForm([
            'type' => 'business', 'first_name' => 'Karl', 'last_name' => 'Weber', 'email' => 'Karl.Weber@Example.test',
            'phone' => '+4915112345678', 'group_id' => $group->id, 'tax_id' => 'DE123456789', 'accepts_marketing' => true,
            'addresses' => [
                ['label' => 'HQ', 'country_code' => 'DE', 'city' => 'Berlin', 'line1' => 'Invalidenstr. 43', 'postcode' => '10115', 'is_default_billing' => true],
                ['label' => 'Warehouse', 'country_code' => 'DE', 'city' => 'Hamburg', 'line1' => 'Hafenstr. 1', 'is_default_shipping' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $customer = Customer::query()->where('email', 'karl.weber@example.test')->sole();
    expect($customer->group_id)->toBe($group->id)
        ->and($customer->tax_id)->toBe('DE123456789')
        ->and($customer->marketing_consent_at)->not->toBeNull()
        ->and($customer->addresses)->toHaveCount(2)
        ->and($customer->defaultBillingAddress->label)->toBe('HQ')
        ->and($customer->defaultShippingAddress->label)->toBe('Warehouse');
});

it('rejects duplicate emails regardless of case and malformed phones', function () {
    Livewire::test(CreateCustomer::class)
        ->fillForm(['type' => 'person', 'first_name' => 'A', 'last_name' => 'B', 'email' => 'ANNA.SMIRNOVA@example.test', 'phone' => '8-916-123', 'group_id' => CustomerGroup::query()->value('id')])
        ->call('create')
        ->assertHasFormErrors(['email', 'phone']);
});

it('updates a customer through the Update action', function () {
    $customer = Customer::query()->where('email', 'anna.smirnova@example.test')->firstOrFail();

    Livewire::test(EditCustomer::class, ['record' => $customer->public_id])
        ->fillForm(['first_name' => 'Anastasia', 'accepts_marketing' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($customer->fresh())->first_name->toBe('Anastasia')->marketing_consent_at->toBeNull();
    $this->assertDatabaseHas('core_outbox_messages', ['name' => 'customer.customer.updated', 'aggregate_id' => $customer->id]);
});

it('anonymizes from the view page only after the email is retyped', function () {
    $customer = Customer::query()->where('email', 'anna.smirnova@example.test')->firstOrFail();

    Livewire::test(ViewCustomer::class, ['record' => $customer->public_id])
        ->callAction('anonymize', ['confirmation' => 'wrong@example.test'])
        ->assertHasActionErrors(['confirmation']);
    expect($customer->fresh()->isAnonymized())->toBeFalse();

    Livewire::test(ViewCustomer::class, ['record' => $customer->public_id])
        ->callAction('anonymize', ['confirmation' => $customer->email])
        ->assertHasNoActionErrors();

    $fresh = $customer->fresh();
    expect($fresh->isAnonymized())->toBeTrue()->and($fresh->addresses()->count())->toBe(0);
    $this->assertDatabaseHas('core_outbox_messages', ['name' => 'customer.customer.anonymized', 'aggregate_id' => $customer->id]);

    Livewire::test(ViewCustomer::class, ['record' => $customer->public_id])->assertActionHidden('anonymize');
});

it('manages addresses and default toggles in the relation manager', function () {
    $customer = Customer::factory()->create();
    $a = Address::factory()->for($customer)->defaultBilling()->defaultShipping()->create(['label' => 'Home']);
    $b = Address::factory()->for($customer)->create(['label' => 'Office']);

    $manager = fn () => Livewire::test(AddressesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class]);

    $manager()->assertOk()->assertCanSeeTableRecords([$a, $b]);

    $manager()->callTableAction('create', data: ['label' => 'Depot', 'country_code' => 'RU', 'city' => 'Kazan', 'line1' => 'Baumana 7'])->assertHasNoTableActionErrors();
    expect($customer->addresses()->count())->toBe(3);

    $manager()->call('updateTableColumnState', 'is_default_shipping', (string) $b->getKey(), true);
    expect($b->fresh()->is_default_shipping)->toBeTrue()->and($a->fresh()->is_default_shipping)->toBeFalse()->and($a->fresh()->is_default_billing)->toBeTrue();

    $manager()->callTableAction('delete', $a);
    expect($customer->addresses()->where('is_default_billing', true)->exists())->toBeTrue();
});

it('creates and edits customer groups in modals', function () {
    Livewire::test(ManageCustomerGroups::class)
        ->callAction('create', ['code' => 'partner', 'name' => ['ru' => 'Партнёры', 'en' => 'Partners'], 'is_b2b' => true])
        ->assertHasNoActionErrors();

    $group = CustomerGroup::query()->where('code', 'partner')->sole();
    expect($group->is_b2b)->toBeTrue()->and($group->getTranslation('name', 'en'))->toBe('Partners');

    Livewire::test(ManageCustomerGroups::class)
        ->callAction('create', ['code' => 'partner', 'name' => ['ru' => 'Дубль']])
        ->assertHasActionErrors(['code']);
});

it('seeds demo customers idempotently', function () {
    $count = Customer::query()->count();
    expect($count)->toBeGreaterThanOrEqual(20)
        ->and(CustomerGroup::query()->pluck('code')->all())->toEqualCanonicalizing(['retail', 'wholesale', 'vip'])
        ->and(Customer::query()->whereHas('addresses')->count())->toBe($count);

    $this->seed(CustomerSeeder::class);

    expect(Customer::query()->count())->toBe($count)->and(CustomerGroup::query()->count())->toBe(3);
});

it('anonymizes a soft-deleted customer from the view page', function () {
    $customer = Customer::factory()->create(['email' => 'trashed@example.test']);
    $customer->delete();

    Livewire::test(ViewCustomer::class, ['record' => $customer->public_id])
        ->callAction('anonymize', ['confirmation' => 'trashed@example.test'])
        ->assertHasNoActionErrors();

    expect(Customer::withTrashed()->find($customer->id)->isAnonymized())->toBeTrue();
});

it('shows a notification instead of failing when a restore collides with an active email', function () {
    $old = Customer::factory()->create(['email' => 'clash@example.test']);
    $old->delete();
    $active = Customer::factory()->create(['email' => 'clash@example.test']);

    Livewire::test(EditCustomer::class, ['record' => $old->public_id])
        ->callAction('restore')
        ->assertNotified(__('customer::customers.errors.restore_email_taken'));
    expect($old->fresh()->trashed())->toBeTrue();

    Livewire::test(ListCustomers::class)
        ->filterTable('trashed', true)
        ->callTableAction('restore', $old)
        ->assertNotified(__('customer::customers.errors.restore_email_taken'));
    expect($old->fresh()->trashed())->toBeTrue();

    Livewire::test(ListCustomers::class)
        ->filterTable('trashed', true)
        ->callTableBulkAction('restore', [$old]);
    expect($old->fresh()->trashed())->toBeTrue();

    $active->delete();
    Livewire::test(EditCustomer::class, ['record' => $old->public_id])->callAction('restore');
    expect($old->fresh()->trashed())->toBeFalse();
});
