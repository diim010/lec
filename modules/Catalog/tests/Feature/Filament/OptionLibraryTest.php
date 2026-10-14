<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Filament\Resources\Options\OptionResource;
use Modules\Catalog\Filament\Resources\Options\Pages\CreateOption;
use Modules\Catalog\Filament\Resources\Options\Pages\EditOption;
use Modules\Catalog\Filament\Resources\Options\Pages\ListOptions;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('creates an option with values, price modifiers and swatches', function () {
    Livewire::test(CreateOption::class)
        ->fillForm([
            'name' => ['ru' => 'Цвет', 'en' => 'Color'],
            'code' => 'color',
            'type' => 'swatch',
            'values' => [
                ['label' => ['ru' => 'Красный', 'en' => 'Red'], 'code' => 'red', 'swatch' => '#dc2626', 'price_modifier_type' => 'none', 'sku_suffix' => 'RD'],
                ['label' => ['ru' => 'Золотой', 'en' => ''], 'code' => 'gold', 'swatch' => '#facc15', 'price_modifier_type' => 'fixed', 'price_amount' => '150.50', 'weight_modifier_grams' => 5],
                ['label' => ['ru' => 'Премиум', 'en' => 'Premium'], 'code' => 'premium', 'price_modifier_type' => 'percent', 'price_modifier_percent' => '12.5'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $option = Option::query()->where('code', 'color')->sole();
    $values = $option->values()->get()->keyBy('code');

    expect($option->type)->toBe(OptionType::Swatch)
        ->and($values)->toHaveCount(3)
        ->and($values['red']->swatch)->toBe('#dc2626')
        ->and($values['red']->sku_suffix)->toBe('RD')
        ->and($values['gold']->price_modifier_type->value)->toBe('fixed')
        ->and($values['gold']->price_modifier_amounts)->toBe(['RUB' => 15050])
        ->and($values['gold']->weight_modifier_grams)->toBe(5)
        ->and($values['gold']->getTranslations('label'))->toBe(['ru' => 'Золотой'])
        ->and($values['premium']->price_modifier_percent)->toBe('12.5000')
        ->and($values->pluck('sort')->all())->toBe([1, 2, 3]);
});

it('keeps only the limits of the chosen type and requires a unique code', function () {
    Option::factory()->create(['code' => 'taken']);

    Livewire::test(CreateOption::class)
        ->fillForm(['name' => ['ru' => 'Дубль'], 'code' => 'taken', 'type' => 'text'])
        ->call('create')
        ->assertHasFormErrors(['code']);

    Livewire::test(CreateOption::class)
        ->fillForm(['name' => ['ru' => 'Надпись'], 'code' => 'engraving', 'type' => 'text', 'config' => ['max_length' => 20, 'min' => 5, 'max' => 9]])
        ->call('create')
        ->assertHasNoFormErrors();

    $option = Option::query()->where('code', 'engraving')->sole();
    expect($option->config)->toBe(['max_length' => 20])->and($option->values()->count())->toBe(0);
});

it('edits values and reorders them, keeping the code and type locked', function () {
    $option = Option::factory()->withValues(['s' => 'S', 'm' => 'M'])->create(['code' => 'size']);
    $m = $option->values->firstWhere('code', 'm');

    $component = Livewire::test(EditOption::class, ['record' => $option->public_id])
        ->assertFormSet(['code' => 'size', 'type' => OptionType::Select]);

    $values = $component->get('data.values');
    $first = array_key_first($values);
    $last = array_key_last($values);
    $component
        ->set('data.values', [$last => $values[$last], $first => [...$values[$first], 'label' => ['ru' => 'Малый', 'en' => 'Small']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($option->values()->get()->pluck('code')->all())->toBe(['m', 's'])
        ->and($m->fresh()->sort)->toBe(1)
        ->and($option->values()->where('code', 's')->first()->getTranslation('label', 'en'))->toBe('Small');
});

it('blocks deleting an option that products use and shows where it is used', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red']]], 'USES-COLOR');
    $color = Option::query()->where('code', 'color')->sole();
    $free = Option::factory()->create(['code' => 'free']);

    Livewire::test(ListOptions::class)
        ->assertCanSeeTableRecords([$color, $free])
        ->assertTableActionDisabled('delete', $color)
        ->assertTableActionEnabled('delete', $free)
        ->callTableAction('delete', $free);
    expect(Option::query()->whereKey($free->id)->exists())->toBeFalse();

    Livewire::test(EditOption::class, ['record' => $color->public_id])
        ->assertSee('USES-COLOR')
        ->assertActionDisabled('delete');
    expect(Option::query()->whereKey($color->id)->exists())->toBeTrue();
});

it('filters the library by type and by usage', function () {
    F::product(['color' => ['values' => ['red' => 'Red']]], 'P1');
    $color = Option::query()->where('code', 'color')->sole();
    $text = Option::factory()->ofType(OptionType::Text)->create(['code' => 'note']);

    Livewire::test(ListOptions::class)->filterTable('type', ['text'])->call('applyTableFilters')
        ->assertCanSeeTableRecords([$text])->assertCanNotSeeTableRecords([$color]);

    session()->flush();
    Livewire::test(ListOptions::class)->filterTable('in_use', true)->call('applyTableFilters')
        ->assertCanSeeTableRecords([$color])->assertCanNotSeeTableRecords([$text]);

    $this->get(OptionResource::getUrl('index'))->assertOk();
});

it('requires catalog.options permissions', function () {
    $this->actingAs($this->userWithPermissions(['catalog.products.view']));

    $this->get(OptionResource::getUrl('index'))->assertForbidden();
    $this->get(OptionResource::getUrl('create'))->assertForbidden();
});
