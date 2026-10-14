<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Filament\Pages\ManageTaxRates;
use Modules\Tax\Filament\Resources\TaxClasses\Pages\ManageTaxClasses;
use Modules\Tax\Filament\Resources\TaxRules\Pages\CreateTaxRule;
use Modules\Tax\Filament\Resources\TaxRules\Pages\EditTaxRule;
use Modules\Tax\Filament\Resources\TaxRules\Pages\ListTaxRules;
use Modules\Tax\Filament\Resources\TaxZones\Pages\CreateTaxZone;
use Modules\Tax\Filament\Resources\TaxZones\Pages\EditTaxZone;
use Modules\Tax\Filament\Resources\TaxZones\Pages\ListTaxZones;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed([LocalizationSeeder::class, TaxSeeder::class]);
    $this->actingAs($this->superAdmin());
});

it('renders every tax screen inside the settings cluster', function () {
    foreach ([ListTaxZones::class, CreateTaxZone::class, ManageTaxClasses::class, ListTaxRules::class, CreateTaxRule::class, ManageTaxRates::class] as $page) {
        Livewire::test($page)->assertOk();
    }

    Livewire::test(EditTaxZone::class, ['record' => TaxZone::where('code', 'DE')->value('public_id')])->assertOk();
    Livewire::test(EditTaxRule::class, ['record' => TaxRule::sole()->public_id])->assertOk();

    $this->get('/admin/settings/tax-rates')->assertOk()->assertSee('19')->assertSee('Налоги');
    $this->get('/admin/settings/tax-zones')->assertOk();
});

it('lists zones and classes in their tables', function () {
    Livewire::test(ListTaxZones::class)
        ->assertCanSeeTableRecords(TaxZone::all())
        ->searchTable('Germany')->assertCanSeeTableRecords(TaxZone::where('code', 'DE')->get())->assertCanNotSeeTableRecords(TaxZone::where('code', 'RU')->get());

    Livewire::test(ManageTaxClasses::class)->assertCanSeeTableRecords(TaxClass::all());
});

it('creates a zone with members through the form', function () {
    Livewire::test(CreateTaxZone::class)
        ->fillForm([
            'code' => 'US-CA', 'name' => ['ru' => 'Калифорния', 'en' => 'California'], 'priority' => 3, 'is_active' => true,
            'members' => [['country_code' => 'US', 'region_code' => 'ca', 'postcode_pattern' => null], ['country_code' => 'US', 'region_code' => null, 'postcode_pattern' => '90*']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $zone = TaxZone::where('code', 'US-CA')->with('members')->sole();
    expect($zone->getTranslation('name', 'en'))->toBe('California')
        ->and($zone->members)->toHaveCount(2)
        ->and($zone->members->pluck('region_code')->filter()->all())->toBe(['CA']);
});

it('requires at least one member and a default-locale name', function () {
    Livewire::test(CreateTaxZone::class)
        ->fillForm(['code' => 'EMPTY', 'name' => ['ru' => ''], 'members' => []])
        ->call('create')
        ->assertHasFormErrors(['members', 'name.ru']);
});

it('loads existing translations and members into the zone edit form', function () {
    $zone = TaxZone::where('code', 'FR')->first();

    Livewire::test(EditTaxZone::class, ['record' => $zone->public_id])
        ->assertFormSet(['code' => 'FR', 'name.en' => 'France', 'name.ru' => 'Франция'])
        ->fillForm(['priority' => 4])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($zone->refresh()->priority)->toBe(4)->and($zone->members()->count())->toBe(1);
});

it('creates tax classes from the modal and keeps a single default', function () {
    Livewire::test(ManageTaxClasses::class)
        ->callAction('create', ['code' => 'super_reduced', 'kind' => 'reduced', 'name' => ['ru' => 'Сниженная 2', 'en' => 'Super reduced'], 'is_active' => true, 'is_default' => true])
        ->assertHasNoActionErrors();

    expect(TaxClass::where('is_default', true)->pluck('code')->all())->toBe(['super_reduced']);
});

it('hides deletion for classes that are in use', function () {
    $unused = TaxClass::create(['code' => 'temp', 'name' => ['ru' => 'tmp', 'en' => 'tmp'], 'kind' => 'standard']);

    Livewire::test(ManageTaxClasses::class)
        ->assertTableActionHidden('delete', TaxClass::where('code', 'standard')->first())
        ->assertTableActionHidden('delete', TaxClass::where('code', 'reduced')->first())
        ->assertTableActionVisible('delete', $unused)
        ->callTableAction('delete', $unused);

    expect(TaxClass::where('code', 'temp')->exists())->toBeFalse();
});

describe('rate matrix', function () {
    it('shows the current rate of every zone x class cell', function () {
        Livewire::test(ManageTaxRates::class)
            ->assertSee('Германия')
            ->assertSee('19 %')
            ->assertSee('5.5 %')
            ->assertSee('10 %');
    });

    it('opens the cell modal prefilled with the current rate', function () {
        $rate = TaxRate::where('code', 'DE_VAT_19')->first();

        Livewire::test(ManageTaxRates::class)
            ->mountAction('editRate', ['zone' => $rate->zone_id, 'class' => $rate->class_id, 'rate' => $rate->id])
            ->assertActionMounted('editRate')
            ->assertFormSet(['rate' => '19.0000', 'mode' => 'new', 'priority' => 0, 'zone_id' => $rate->zone_id], 'mountedActionSchema0');
    });

    it('creates a rate for an empty cell', function () {
        $zone = TaxZone::where('code', 'RU')->first();
        $exempt = TaxClass::where('code', 'exempt')->first();

        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['rate' => '12.5', 'valid_from' => '2026-01-01', 'is_compound' => false, 'priority' => 0], ['zone' => $zone->id, 'class' => $exempt->id])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $rate = TaxRate::where('zone_id', $zone->id)->where('class_id', $exempt->id)->sole();
        expect($rate->rate)->toBe('12.5000')->and($rate->valid_from->toDateString())->toBe('2026-01-01')->and($rate->code)->toBe('RU_EXEMPT_12_5');
    });

    it('changes an existing rate from a date by closing the previous period', function () {
        $old = TaxRate::where('code', 'RU_VAT_20')->first();

        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['mode' => 'new', 'rate' => '22', 'valid_from' => '2027-01-01'], ['zone' => $old->zone_id, 'class' => $old->class_id, 'rate' => $old->id])
            ->assertHasNoActionErrors();

        $new = TaxRate::where('zone_id', $old->zone_id)->where('class_id', $old->class_id)->where('rate', '22')->sole();
        expect($old->refresh()->valid_to->toDateString())->toBe('2027-01-01')
            ->and($new->valid_from->toDateString())->toBe('2027-01-01')
            ->and($new->valid_to)->toBeNull();
    });

    it('refuses a new rate that does not start after the current one', function () {
        $old = TaxRate::where('code', 'RU_VAT_20')->first();

        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['mode' => 'new', 'rate' => '22', 'valid_from' => '2019-01-01'], ['zone' => $old->zone_id, 'class' => $old->class_id, 'rate' => $old->id])
            ->assertHasActionErrors(['valid_from']);

        expect(TaxRate::where('zone_id', $old->zone_id)->where('class_id', $old->class_id)->count())->toBe(1);
    });

    it('corrects the current record in place', function () {
        $rate = TaxRate::where('code', 'RU_VAT_10')->first();

        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['mode' => 'correct', 'rate' => '10.5', 'valid_from' => '2019-01-01'], ['zone' => $rate->zone_id, 'class' => $rate->class_id, 'rate' => $rate->id])
            ->assertHasNoActionErrors();

        expect($rate->refresh()->rate)->toBe('10.5000')->and(TaxRate::where('zone_id', $rate->zone_id)->where('class_id', $rate->class_id)->count())->toBe(1);
    });

    it('reports an overlapping period instead of failing', function () {
        $zone = TaxZone::where('code', 'DE')->first();
        $reduced = TaxClass::where('code', 'reduced')->first();
        // an earlier, closed period 2015-2020 then a "new" rate from 2030 with a different priority is fine,
        // but a correction that stretches the existing period over a later record overlaps
        TaxRate::create(['zone_id' => $zone->id, 'class_id' => $reduced->id, 'code' => 'DE_OLD', 'name' => ['en' => 'old'], 'rate' => '5', 'valid_from' => '2015-01-01', 'valid_to' => '2021-01-01']);
        $old = TaxRate::where('code', 'DE_OLD')->first();

        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['mode' => 'correct', 'rate' => '5', 'valid_from' => '2015-01-01', 'valid_to' => '2022-01-01'], ['zone' => $zone->id, 'class' => $reduced->id, 'rate' => $old->id])
            ->assertNotified(__('tax::rates.overlap'));

        expect($old->refresh()->valid_to->toDateString())->toBe('2021-01-01');
    });

    it('filters by the as-of date and zone search', function () {
        $page = Livewire::test(ManageTaxRates::class)
            ->set('search', 'Франция')
            ->assertSee('Франция')
            ->assertDontSee('Германия')
            ->set('search', '');

        $currentRates = fn () => collect($page->instance()->matrix()['zones'])->flatMap(fn ($z) => collect($z['cells'])->pluck('current')->flatten(1))->count();

        expect($currentRates())->toBeGreaterThan(0);
        $page->set('asOf', '2000-01-01');
        expect($currentRates())->toBe(0);
    });

    it('marks cells with a scheduled change', function () {
        $rate = TaxRate::where('code', 'DE_VAT_19')->first();
        Livewire::test(ManageTaxRates::class)
            ->callAction('editRate', ['mode' => 'new', 'rate' => '21', 'valid_from' => '2031-01-01'], ['zone' => $rate->zone_id, 'class' => $rate->class_id, 'rate' => $rate->id]);

        Livewire::test(ManageTaxRates::class)->assertSee(__('tax::rates.upcoming', ['date' => '2031-01-01', 'rate' => '21']));
    });

    it('is read-only without create permission', function () {
        $this->actingAs($this->userWithPermissions(['tax.rates.view']));
        $rate = TaxRate::where('code', 'RU_VAT_20')->first();

        $page = Livewire::test(ManageTaxRates::class)->assertOk();
        expect($page->instance()->canEdit())->toBeFalse();

        $page->callAction('editRate', ['rate' => '99', 'valid_from' => '2030-01-01'], ['zone' => $rate->zone_id, 'class' => $rate->class_id, 'rate' => $rate->id]);

        expect(TaxRate::where('rate', '99')->exists())->toBeFalse();
    });

    it('is not reachable without the tax.rates.view permission', function () {
        $this->actingAs($this->userWithPermissions(['tax.zones.view']));

        expect(ManageTaxRates::canAccess())->toBeFalse();
    });
});

describe('rules', function () {
    it('creates an EU reverse-charge rule with structured conditions', function () {
        Livewire::test(CreateTaxRule::class)
            ->fillForm([
                'name' => 'Nordic B2B', 'type' => 'reverse_charge', 'priority' => 4, 'is_active' => true, 'stop_processing' => true,
                'conditions' => ['customer_type' => 'business', 'tax_id_status' => 'valid', 'both_in' => 'EU', 'seller_country_ne_buyer' => true, 'has_exemption_certificate' => false, 'zone_ids' => [], 'class_codes' => ['standard']],
                'legal_note' => ['ru' => 'Обратное начисление', 'en' => 'Reverse charge'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $rule = TaxRule::where('name', 'Nordic B2B')->sole();
        expect(collect($rule->conditions)->sortKeys()->all())->toBe(['both_in' => 'EU', 'class_codes' => ['standard'], 'customer_type' => 'business', 'seller_country_ne_buyer' => true, 'tax_id_status' => 'valid'])
            ->and($rule->action)->toBe(['rate' => '0', 'reverse_charge' => true])
            ->and($rule->getTranslation('legal_note', 'en'))->toBe('Reverse charge');
    });

    it('requires a rate for override rules and stores it', function () {
        Livewire::test(CreateTaxRule::class)
            ->fillForm(['name' => 'Books', 'type' => 'rate_override', 'priority' => 1])
            ->call('create')
            ->assertHasFormErrors(['action.rate' => 'required']);

        Livewire::test(CreateTaxRule::class)
            ->fillForm(['name' => 'Books', 'type' => 'rate_override', 'priority' => 1, 'action' => ['rate' => '5'], 'conditions' => ['class_codes' => ['reduced']]])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(TaxRule::where('name', 'Books')->sole()->action)->toBe(['rate' => '5', 'reverse_charge' => false]);
    });

    it('edits a seeded rule, keeping its conditions', function () {
        $rule = TaxRule::sole();

        Livewire::test(EditTaxRule::class, ['record' => $rule->public_id])
            ->assertFormSet(['conditions.customer_type' => 'business', 'conditions.both_in' => 'EU', 'legal_note.en' => 'Reverse charge — Art. 196 Directive 2006/112/EC'])
            ->fillForm(['priority' => 20])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($rule->refresh()->priority)->toBe(20)->and($rule->conditions['seller_country_ne_buyer'])->toBeTrue();
    });

    it('lists rules with a condition summary', function () {
        Livewire::test(ListTaxRules::class)->assertCanSeeTableRecords(TaxRule::all())->assertSee('B2B');
    });
});
