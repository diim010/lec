<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\CreatePriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\EditPriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\ListPriceRules;
use Modules\Pricing\Tests\Support\PricingFixtures as F;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('renders the rule screens in the catalog cluster', function () {
    $rule = PriceRule::factory()->create();

    $this->get('/admin/catalog/price-rules')->assertOk()->assertSee($rule->name);
    Livewire::test(ListPriceRules::class)->assertOk()->assertCanSeeTableRecords([$rule]);
    Livewire::test(CreatePriceRule::class)->assertOk();
    Livewire::test(EditPriceRule::class, ['record' => $rule->public_id])->assertOk();
});

it('creates a percent rule with structured conditions', function () {
    $list = F::list('retail-rub');
    $group = DB::table('cust_customer_groups')->insertGetId(['public_id' => (string) Str::ulid(), 'code' => 'vip', 'name' => json_encode(['ru' => 'VIP', 'en' => 'VIP']), 'created_at' => now(), 'updated_at' => now()]);

    Livewire::test(CreatePriceRule::class)
        ->fillForm([
            'name' => 'Spring', 'price_list_id' => $list->id, 'action_type' => 'percent_off', 'action_value' => '12.5',
            'conditions' => ['customer_group_ids' => [$group], 'min_quantity' => '3'], 'priority' => 4, 'stop_processing' => true, 'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = PriceRule::query()->sole();
    expect($rule->action)->toBe(['type' => 'percent_off', 'value' => '12.5'])
        ->and($rule->conditions)->toEqual(['customer_group_ids' => [$group], 'min_quantity' => '3.0000'])
        ->and($rule->price_list_id)->toBe($list->id)
        ->and($rule->stop_processing)->toBeTrue();
});

it('creates fixed-amount rules from per-currency rows in major units', function () {
    Livewire::test(CreatePriceRule::class)
        ->fillForm([
            'name' => 'Fixed off', 'action_type' => 'fixed_off',
            'action_amounts' => [['currency' => 'RUB', 'amount' => '150.50'], ['currency' => 'EUR', 'amount' => '2']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PriceRule::query()->sole()->action)->toEqual(['type' => 'fixed_off', 'amounts' => ['RUB' => '15050', 'EUR' => '200']]);
});

it('creates tier tables and refuses duplicate tiers', function () {
    Livewire::test(CreatePriceRule::class)
        ->fillForm(['name' => 'Tiers', 'action_type' => 'tier_table', 'action_tiers' => [['min_qty' => '50', 'percent' => '10'], ['min_qty' => '10', 'percent' => '5']]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PriceRule::query()->sole()->action['tiers'])->toBe([['min_qty' => '10', 'percent' => '5'], ['min_qty' => '50', 'percent' => '10']]);

    Livewire::test(CreatePriceRule::class)
        ->fillForm(['name' => 'Dup', 'action_type' => 'tier_table', 'action_tiers' => [['min_qty' => '10', 'percent' => '5'], ['min_qty' => '10', 'percent' => '7']]])
        ->call('create')
        ->assertHasFormErrors();
});

it('validates required action fields per action type', function () {
    Livewire::test(CreatePriceRule::class)->fillForm(['name' => 'x', 'action_type' => 'percent_off', 'action_value' => null])->call('create')->assertHasFormErrors(['action_value']);
    Livewire::test(CreatePriceRule::class)->fillForm(['name' => 'x', 'action_type' => 'percent_off', 'action_value' => '150'])->call('create')->assertHasFormErrors(['action_value']);
    Livewire::test(CreatePriceRule::class)->fillForm(['name' => 'x', 'action_type' => 'fixed_price', 'action_amounts' => []])->call('create')->assertHasFormErrors(['action_amounts']);
    Livewire::test(CreatePriceRule::class)->fillForm(['name' => 'x', 'action_type' => 'tier_table', 'action_tiers' => []])->call('create')->assertHasFormErrors(['action_tiers']);

    expect(PriceRule::query()->count())->toBe(0);
});

it('loads a stored rule into the structured form and saves changes', function () {
    $rule = PriceRule::factory()->acting(['type' => 'fixed_price', 'amounts' => ['RUB' => '77700']], ['channel_ids' => [1]])->create(['name' => 'Fixed']);

    Livewire::test(EditPriceRule::class, ['record' => $rule->public_id])
        ->assertFormSet(['name' => 'Fixed', 'action_type' => PriceRuleActionType::FixedPrice])
        ->assertFormSet(function (array $state): void {
            expect(array_values($state['action_amounts']))->toEqual([['currency' => 'RUB', 'amount' => '777.00']]);
        })
        ->fillForm(['name' => 'Fixed v2', 'action_amounts' => [['currency' => 'RUB', 'amount' => '800']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($rule->refresh()->name)->toBe('Fixed v2')->and($rule->action['amounts'])->toBe(['RUB' => '80000']);
});

it('toggles activity inline only with the update permission and deletes rules', function () {
    $rule = PriceRule::factory()->create(['is_active' => true]);

    Livewire::test(ListPriceRules::class)
        ->call('updateTableColumnState', 'is_active', $rule->getKey(), false);
    expect($rule->refresh()->is_active)->toBeFalse();

    $this->actingAs($this->userWithPermissions(['pricing.rules.view']));
    Livewire::test(ListPriceRules::class)->call('updateTableColumnState', 'is_active', $rule->getKey(), true);
    expect($rule->refresh()->is_active)->toBeFalse();

    $this->actingAs($this->superAdmin());
    Livewire::test(ListPriceRules::class)->callAction(TestAction::make('delete')->table($rule));
    expect(PriceRule::query()->count())->toBe(0);
});

it('summarises conditions and actions in the table and filters by action type', function () {
    $percent = PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'], ['min_quantity' => '5'])->create(['name' => 'Percent']);
    $fixed = PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['RUB' => '5000']])->create(['name' => 'Fixed']);

    Livewire::test(ListPriceRules::class)
        ->assertCanSeeTableRecords([$percent, $fixed])
        ->assertSee('−10 %')
        ->filterTable('action_type', 'fixed_off')
        ->assertCanSeeTableRecords([$fixed])
        ->assertCanNotSeeTableRecords([$percent]);
});

it('shows the empty state', function () {
    Livewire::test(ListPriceRules::class)->assertSee(__('pricing::rules.empty.heading'));
});
