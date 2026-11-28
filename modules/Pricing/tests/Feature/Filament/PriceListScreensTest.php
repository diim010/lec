<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\CreatePriceList;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\EditPriceList;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\ListPriceLists;
use Modules\Pricing\Filament\Resources\PriceLists\PriceListResource;
use Modules\Pricing\Filament\Resources\PriceLists\RelationManagers\AssignmentsRelationManager;
use Modules\Pricing\Filament\Resources\PriceLists\RelationManagers\PricesRelationManager;
use Modules\Pricing\Tests\Support\PricingFixtures as F;

function pricesManager(PriceList $list)
{
    return Livewire::test(PricesRelationManager::class, ['ownerRecord' => $list, 'pageClass' => EditPriceList::class]);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
    $this->variant = F::variant('SKU-100');
    $this->list = F::list('retail-rub');
});

it('places price lists in the catalog cluster under the Prices sub-group', function () {
    expect(PriceListResource::getCluster())->toBe(CatalogCluster::class)
        ->and(PriceListResource::getNavigationGroup())->toBe(__('pricing::navigation.group'));

    $this->get('/admin/catalog/price-lists')->assertOk()->assertSee('retail-rub');
});

it('renders the list, create and edit screens', function () {
    Livewire::test(ListPriceLists::class)->assertOk()->assertCanSeeTableRecords([$this->list]);
    Livewire::test(CreatePriceList::class)->assertOk();
    Livewire::test(EditPriceList::class, ['record' => $this->list->public_id])->assertOk();
});

it('shows an empty state with a create action when there are no lists', function () {
    $this->list->delete();

    Livewire::test(ListPriceLists::class)->assertSee(__('pricing::price_lists.empty.heading'));
});

it('creates a price list with translations and an automatic conversion setup', function () {
    Livewire::test(CreatePriceList::class)
        ->fillForm([
            'name' => ['ru' => 'Розница EUR', 'en' => 'Retail EUR'], 'code' => 'retail-eur', 'currency' => 'EUR', 'type' => 'retail', 'tax_mode' => 'inclusive',
            'auto_convert' => true,
            'conversion' => ['source_price_list_id' => $this->list->id, 'markup_percent' => '2.5', 'rounding' => ['strategy' => 'ending', 'ending' => 99]],
            'is_active' => true, 'priority' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = PriceList::query()->where('code', 'retail-eur')->sole();
    expect($created->getTranslation('name', 'en'))->toBe('Retail EUR')
        ->and($created->currency)->toBe('EUR')
        ->and($created->auto_convert)->toBeTrue()
        ->and($created->sourcePriceListId())->toBe($this->list->id)
        ->and($created->markupPercent())->toBe('2.5')
        ->and($created->roundingConfig())->toEqual(['strategy' => 'ending', 'ending' => 99]);
});

it('validates the create form and keeps parents in the list currency', function () {
    Livewire::test(CreatePriceList::class)
        ->fillForm(['name' => ['ru' => ''], 'code' => 'Bad Code', 'currency' => null])
        ->call('create')
        ->assertHasFormErrors(['name.ru', 'code', 'currency']);

    Livewire::test(CreatePriceList::class)
        ->fillForm(['name' => ['ru' => 'Дубль'], 'code' => 'retail-rub', 'currency' => 'RUB', 'type' => 'retail', 'tax_mode' => 'inclusive'])
        ->call('create')
        ->assertHasFormErrors(['code']);

    Livewire::test(CreatePriceList::class)
        ->fillForm(['name' => ['ru' => 'EUR'], 'code' => 'child-eur', 'currency' => 'EUR', 'type' => 'retail', 'tax_mode' => 'inclusive', 'parent_id' => $this->list->id])
        ->call('create')
        ->assertHasFormErrors(['parent_id']);

    expect(PriceList::query()->count())->toBe(1);
});

it('locks the currency of a list that already has prices', function () {
    F::price($this->list, $this->variant, 1000);

    Livewire::test(EditPriceList::class, ['record' => $this->list->public_id])
        ->assertFormFieldDisabled('currency')
        ->fillForm(['priority' => 4])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->list->refresh()->priority)->toBe(4)->and($this->list->currency)->toBe('RUB');
});

it('deletes lists but reports lists other lists depend on', function () {
    $child = F::list('child-rub', attributes: ['parent_id' => $this->list->id]);

    Livewire::test(ListPriceLists::class)
        ->callAction(TestAction::make('delete')->table($this->list))
        ->assertNotified();
    expect(PriceList::query()->whereKey($this->list->id)->exists())->toBeTrue();

    Livewire::test(ListPriceLists::class)->callAction(TestAction::make('delete')->table($child));
    expect(PriceList::query()->whereKey($child->id)->exists())->toBeFalse();
});

describe('prices relation manager', function () {
    it('lists prices with variant data and edits them inline in major units', function () {
        $base = F::price($this->list, $this->variant, 100000, compareAt: 120000);
        $tier = F::price($this->list, $this->variant, 90000, '10');

        pricesManager($this->list)
            ->assertCanSeeTableRecords([$base, $tier])
            ->assertSee('SKU-100')
            ->assertTableColumnStateSet('price_input', '1000.00', $base)
            ->assertTableColumnStateSet('compare_at_input', '1200.00', $base)
            ->call('updateTableColumnState', 'price_input', $base->getKey(), '1099,90')
            ->call('updateTableColumnState', 'compare_at_input', $tier->getKey(), '1500');

        expect($base->refresh()->price->minor)->toBe(109990)
            ->and($tier->refresh()->compare_at->minor)->toBe(150000)
            ->and($base->price->currency)->toBe('RUB');
    });

    it('rejects invalid inline input', function () {
        $price = F::price($this->list, $this->variant, 100000);

        pricesManager($this->list)->call('updateTableColumnState', 'price_input', $price->getKey(), '-5');
        pricesManager($this->list)->call('updateTableColumnState', 'price_input', $price->getKey(), 'abc');

        expect($price->refresh()->price->minor)->toBe(100000);
    });

    it('adds a tier through the form and refuses overlapping prices', function () {
        $data = ['variant_id' => $this->variant->id, 'min_quantity' => '5', 'amount' => '950', 'compare_at_amount' => null, 'valid_from' => null, 'valid_to' => null];

        pricesManager($this->list)->callAction(TestAction::make('create')->table(), $data)->assertNotified();
        pricesManager($this->list)->callAction(TestAction::make('create')->table(), $data)->assertNotified(__('pricing::errors.price_overlap'));

        $price = Price::query()->sole();
        expect($price->price->minor)->toBe(95000)->and((string) $price->min_quantity)->toBe('5.0000');

        pricesManager($this->list)
            ->callAction(TestAction::make('edit')->table($price), ['variant_id' => $this->variant->id, 'min_quantity' => '5', 'amount' => '905', 'compare_at_amount' => null, 'valid_from' => null, 'valid_to' => null]);
        expect($price->refresh()->price->minor)->toBe(90500);
    });

    it('imports prices pasted from a spreadsheet, all or nothing', function () {
        F::variant('SKU-200');

        pricesManager($this->list)
            ->callAction(TestAction::make('import')->table(), ['data' => "sku;qty;price;compare\nSKU-100;1;1999.90;2499\nsku-100\t10\t1799,5\nSKU-200;;499"])
            ->assertNotified(__('pricing::prices.import.done', ['created' => 3, 'updated' => 0]));

        expect(Price::query()->count())->toBe(3)
            ->and(Price::query()->where('min_quantity', 10)->sole()->price->minor)->toBe(179950);

        pricesManager($this->list)
            ->callAction(TestAction::make('import')->table(), ['data' => "SKU-100;1;2000\nUNKNOWN;1;10"])
            ->assertNotified(__('pricing::prices.import.failed'));
        expect(Price::query()->where('min_quantity', 1)->where('variant_id', $this->variant->id)->sole()->price->minor)->toBe(199990);

        pricesManager($this->list)->callAction(TestAction::make('import')->table(), ['data' => 'SKU-100;1;-3'])->assertNotified(__('pricing::prices.import.failed'));
    });

    it('filters tiers and validity states', function () {
        $base = F::price($this->list, $this->variant, 100000);
        $tier = F::price($this->list, $this->variant, 90000, '10');

        pricesManager($this->list)
            ->filterTable('tiers')
            ->assertCanSeeTableRecords([$tier])
            ->assertCanNotSeeTableRecords([$base]);
    });

    it('shows the empty state with both entry points', function () {
        pricesManager($this->list)->assertSee(__('pricing::prices.empty.heading'))->assertSee(__('pricing::prices.actions.import'));
    });
});

describe('assignments relation manager', function () {
    function assignmentsManager(PriceList $list)
    {
        return Livewire::test(AssignmentsRelationManager::class, ['ownerRecord' => $list, 'pageClass' => EditPriceList::class]);
    }

    it('assigns the list to scopes and edits the priority', function () {
        $group = DB::table('cust_customer_groups')->insertGetId(['public_id' => (string) Str::ulid(), 'code' => 'vip', 'name' => json_encode(['ru' => 'VIP', 'en' => 'VIP']), 'created_at' => now(), 'updated_at' => now()]);

        assignmentsManager($this->list)
            ->callAction(TestAction::make('create')->table(), ['customer_group_id' => $group, 'channel_id' => null, 'customer_id' => null, 'company_id' => null, 'priority' => 3])
            ->assertHasNoFormErrors();

        $assignment = PriceListAssignment::query()->sole();
        expect($assignment->customer_group_id)->toBe($group)->and($assignment->priority)->toBe(3);

        assignmentsManager($this->list)->assertSee('VIP')
            ->callAction(TestAction::make('edit')->table($assignment), ['priority' => 8]);
        expect($assignment->refresh()->priority)->toBe(8);

        assignmentsManager($this->list)->callAction(TestAction::make('delete')->table($assignment));
        expect(PriceListAssignment::query()->count())->toBe(0);
    });

    it('requires at least one scope', function () {
        assignmentsManager($this->list)
            ->callAction(TestAction::make('create')->table(), ['channel_id' => null, 'customer_group_id' => null, 'customer_id' => null, 'company_id' => null, 'priority' => 0])
            ->assertHasFormErrors(['channel_id', 'customer_group_id', 'customer_id', 'company_id']);
    });
});
