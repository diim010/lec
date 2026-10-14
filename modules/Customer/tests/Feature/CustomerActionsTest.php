<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Customer\Application\Actions\AnonymizeCustomer;
use Modules\Customer\Application\Actions\DeleteAddress;
use Modules\Customer\Application\Actions\ExportCustomerData;
use Modules\Customer\Application\Actions\RegisterCustomer;
use Modules\Customer\Application\Actions\RestoreCustomer;
use Modules\Customer\Application\Actions\SaveAddress;
use Modules\Customer\Application\Actions\UpdateCustomer;
use Modules\Customer\Domain\Enums\CustomerStatus;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Spatie\Activitylog\Models\Activity;

function outboxEvents(string $name): Collection
{
    return DB::table('core_outbox_messages')->where('name', $name)->get();
}

it('registers a customer in the default group, normalizes email and stamps marketing consent', function () {
    $default = CustomerGroup::factory()->default()->create();
    CustomerGroup::factory()->create();

    $customer = RegisterCustomer::make()->handle([
        'type' => 'business', 'email' => '  Ivan.Petrov@Example.TEST ', 'first_name' => 'Ivan', 'last_name' => 'Petrov',
        'tax_id' => '7701234567', 'accepts_marketing' => true,
    ]);

    expect($customer->group_id)->toBe($default->id)
        ->and($customer->email)->toBe('ivan.petrov@example.test')
        ->and($customer->marketing_consent_at)->not->toBeNull()
        ->and($customer->status)->toBe(CustomerStatus::Active)
        ->and($customer->public_id)->toHaveLength(26);

    $events = outboxEvents('customer.customer.registered');
    expect($events)->toHaveCount(1);
    $payload = json_decode($events->first()->payload, true)['data'];
    expect($payload)->toMatchArray(['customer_id' => $customer->id, 'group_id' => $default->id, 'type' => 'business'])
        ->and($events->first()->payload)->not->toContain('ivan.petrov');
});

it('drops the tax id of a person and clears consent when withdrawn', function () {
    CustomerGroup::factory()->default()->create();

    $customer = RegisterCustomer::make()->handle([
        'type' => 'person', 'email' => 'a@example.test', 'first_name' => 'A', 'last_name' => 'B', 'tax_id' => '123', 'accepts_marketing' => true,
    ]);
    expect($customer->tax_id)->toBeNull()->and($customer->marketing_consent_at)->not->toBeNull();

    $customer = UpdateCustomer::make()->handle($customer, ['accepts_marketing' => false]);
    expect($customer->fresh()->marketing_consent_at)->toBeNull();
});

it('makes the first address the default for both types and lets a new default replace the old one', function () {
    CustomerGroup::factory()->default()->create();
    $customer = RegisterCustomer::make()->handle(
        ['email' => 'a@example.test', 'first_name' => 'A', 'last_name' => 'B'],
        [
            ['country_code' => 'RU', 'city' => 'Moscow', 'line1' => 'Tverskaya 1'],
            ['country_code' => 'DE', 'city' => 'Berlin', 'line1' => 'Invalidenstr. 43', 'is_default_shipping' => true],
        ],
    );

    [$first, $second] = $customer->addresses()->orderBy('id')->get()->all();

    expect($first->is_default_billing)->toBeTrue()
        ->and($first->is_default_shipping)->toBeFalse()
        ->and($second->is_default_shipping)->toBeTrue()
        ->and($second->is_default_billing)->toBeFalse();
});

it('promotes another address when the default one is deleted', function () {
    $customer = Customer::factory()->create();
    $first = Address::factory()->for($customer)->defaultBilling()->defaultShipping()->create();
    $second = Address::factory()->for($customer)->create();

    DeleteAddress::make()->handle($first);

    expect($first->fresh()->trashed())->toBeTrue()
        ->and($second->fresh()->is_default_billing)->toBeTrue()
        ->and($second->fresh()->is_default_shipping)->toBeTrue();
});

it('records an updated event with attribute names only, and a group change event', function () {
    $customer = Customer::factory()->create();
    $other = CustomerGroup::factory()->create();

    UpdateCustomer::make()->handle($customer, ['phone' => '+79991234567', 'group_id' => $other->id]);

    $updated = json_decode(outboxEvents('customer.customer.updated')->sole()->payload, true)['data'];
    expect($updated['changed'])->toEqualCanonicalizing(['phone', 'group_id'])
        ->and(json_encode($updated))->not->toContain('79991234567');

    $changed = json_decode(outboxEvents('customer.customer.group_changed')->sole()->payload, true)['data'];
    expect($changed)->toMatchArray(['to_group_id' => $other->id]);
});

it('records nothing when an update changes nothing and rejects updates of anonymized customers', function () {
    $customer = Customer::factory()->create(['first_name' => 'Same']);

    UpdateCustomer::make()->handle($customer, ['first_name' => 'Same']);
    expect(outboxEvents('customer.customer.updated'))->toHaveCount(0);

    AnonymizeCustomer::make()->handle($customer);
    UpdateCustomer::make()->handle($customer, ['first_name' => 'Again']);
})->throws(DomainRuleViolation::class);

it('anonymizes a customer: scrubs personal data, keeps ids and records one outbox event', function () {
    $customer = Customer::factory()->business()->acceptingMarketing()->create([
        'user_id' => 42, 'email' => 'secret@example.test', 'first_name' => 'Secret', 'last_name' => 'Person',
        'phone' => '+79991234567', 'birth_date' => '1990-01-01', 'notes' => 'VIP, likes tea',
    ]);
    Address::factory()->for($customer)->defaultBilling()->count(2)->state(['is_default_billing' => false])->create();
    $id = $customer->id;
    $ulid = $customer->public_id;

    AnonymizeCustomer::make()->handle($customer);
    AnonymizeCustomer::make()->handle($customer);

    $fresh = Customer::query()->findOrFail($id);
    expect($fresh->public_id)->toBe($ulid)
        ->and($fresh->status)->toBe(CustomerStatus::Anonymized)
        ->and($fresh->email)->toBe("anonymized-{$id}@anonymized.invalid")
        ->and($fresh->first_name)->toBe('Anonymized')
        ->and($fresh->phone)->toBeNull()
        ->and($fresh->tax_id)->toBeNull()
        ->and($fresh->birth_date)->toBeNull()
        ->and($fresh->notes)->toBeNull()
        ->and($fresh->user_id)->toBeNull()
        ->and($fresh->accepts_marketing)->toBeFalse()
        ->and($fresh->marketing_consent_at)->toBeNull()
        ->and($fresh->is_active)->toBeFalse()
        ->and(Address::withTrashed()->where('customer_id', $id)->count())->toBe(0);

    $events = outboxEvents('customer.customer.anonymized');
    expect($events)->toHaveCount(1)
        ->and(json_decode($events->sole()->payload, true)['data'])->toMatchArray(['customer_id' => $id, 'customer_ulid' => $ulid]);

    $audit = Activity::query()->where('subject_type', $customer->getMorphClass())->get()->toJson();
    expect($audit)->not->toContain('secret@example.test')->not->toContain('Secret')->not->toContain('79991234567');
});

it('refuses to add addresses to an anonymized customer', function () {
    $customer = Customer::factory()->create();
    AnonymizeCustomer::make()->handle($customer);

    SaveAddress::make()->handle($customer, ['country_code' => 'RU', 'city' => 'X', 'line1' => 'Y']);
})->throws(DomainRuleViolation::class);

it('rejects an update and an address write from a stale instance after anonymization', function () {
    $customer = Customer::factory()->create();
    $stale = Customer::query()->findOrFail($customer->id);

    AnonymizeCustomer::make()->handle($customer);

    expect(fn () => UpdateCustomer::make()->handle($stale, ['first_name' => 'Resurrected']))->toThrow(DomainRuleViolation::class)
        ->and(fn () => SaveAddress::make()->handle($stale, ['country_code' => 'RU', 'city' => 'X', 'line1' => 'Y']))->toThrow(DomainRuleViolation::class)
        ->and(Customer::query()->findOrFail($customer->id)->first_name)->toBe('Anonymized');
});

it('redacts outbox rows and webhook deliveries of the customer on anonymization', function () {
    $customer = Customer::factory()->create(['email' => 'leak@example.test']);
    $other = Customer::factory()->create(['email' => 'keep@example.test']);

    $legacy = fn (Customer $c, string $messageId) => DB::table('core_outbox_messages')->insert([
        'message_id' => $messageId, 'name' => 'customer.customer.registered', 'version' => 1, 'aggregate_type' => 'customer.customer',
        'aggregate_id' => $c->id, 'aggregate_ulid' => $c->public_id, 'occurred_at' => now(),
        'payload' => json_encode(['id' => $messageId, 'event' => 'customer.customer.registered', 'version' => 1, 'occurred_at' => now()->toAtomString(), 'data' => ['email' => $c->email]]),
    ]);
    $legacy($customer, '01JAAAAAAAAAAAAAAAAAAAAAAA');
    $legacy($other, '01JBBBBBBBBBBBBBBBBBBBBBBB');

    $endpointId = DB::table('core_webhook_endpoints')->insertGetId([
        'public_id' => (string) Str::ulid(), 'name' => 'x', 'url' => 'https://example.test/h', 'secret' => 'secret', 'events' => '[]', 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach (['01JAAAAAAAAAAAAAAAAAAAAAAA' => $customer, '01JBBBBBBBBBBBBBBBBBBBBBBB' => $other] as $messageId => $c) {
        DB::table('core_webhook_deliveries')->insert([
            'public_id' => (string) Str::ulid(), 'endpoint_id' => $endpointId, 'message_id' => $messageId, 'event' => 'customer.created',
            'payload' => json_encode(['id' => $messageId, 'event' => 'customer.customer.registered', 'data' => ['email' => $c->email]]), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    AnonymizeCustomer::make()->handle($customer);

    $messages = DB::table('core_outbox_messages')->where('aggregate_id', $customer->id)->where('name', 'customer.customer.registered')->get();
    $deliveries = DB::table('core_webhook_deliveries')->where('message_id', '01JAAAAAAAAAAAAAAAAAAAAAAA')->get();

    expect($messages->pluck('payload')->implode(''))->not->toContain('leak@example.test')
        ->and(json_decode($messages->first()->payload, true))->toMatchArray(['id' => '01JAAAAAAAAAAAAAAAAAAAAAAA', 'event' => 'customer.customer.registered', 'redacted' => true])
        ->and(json_decode($messages->first()->payload, true)['aggregate'])->toEqual(['type' => 'customer.customer', 'id' => $customer->public_id])
        ->and($deliveries->pluck('payload')->implode(''))->not->toContain('leak@example.test')
        ->and(DB::table('core_webhook_deliveries')->where('message_id', '01JBBBBBBBBBBBBBBBBBBBBBBB')->value('payload'))->toContain('keep@example.test')
        ->and(DB::table('core_outbox_messages')->where('message_id', '01JBBBBBBBBBBBBBBBBBBBBBBB')->value('payload'))->toContain('keep@example.test');
});

it('logs anonymize and export with the actor and without personal data', function () {
    $actor = $this->superAdmin();
    $this->actingAs($actor);
    $customer = Customer::factory()->create(['email' => 'pii@example.test', 'first_name' => 'Piiname']);

    ExportCustomerData::make()->handle($customer);
    AnonymizeCustomer::make()->handle($customer);

    $logs = Activity::query()->where('subject_type', $customer->getMorphClass())->whereIn('event', ['exported', 'anonymized'])->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->every(fn (Activity $a): bool => $a->causer_id === $actor->getKey()))->toBeTrue()
        ->and($logs->toJson())->not->toContain('pii@example.test')->not->toContain('Piiname');
});

it('exports notes and soft-deleted addresses', function () {
    $customer = Customer::factory()->create(['notes' => 'call after 5']);
    Address::factory()->for($customer)->create(['city' => 'Berlin'])->delete();

    $export = ExportCustomerData::make()->handle($customer);

    expect($export['notes'])->toBe('call after 5')->and($export['addresses'])->toHaveCount(1);
});

it('refuses to restore a customer whose email is taken by an active customer', function () {
    $old = Customer::factory()->create(['email' => 'dup@example.test']);
    $old->delete();
    Customer::factory()->create(['email' => 'dup@example.test']);

    RestoreCustomer::make()->handle($old);
})->throws(DomainRuleViolation::class);
