<?php

use Modules\Tax\Application\Data\TaxClassData;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Contracts\TaxClassDirectory;
use Modules\Tax\Domain\Models\TaxClass;

beforeEach(function () {
    $this->seed(TaxSeeder::class);
    $this->directory = app(TaxClassDirectory::class);
});

it('finds classes by id and code', function () {
    $reduced = TaxClass::where('code', 'reduced')->first();

    $byId = $this->directory->find($reduced->id);
    expect($byId)->toBeInstanceOf(TaxClassData::class)
        ->and($byId->code)->toBe('reduced')->and($byId->kind)->toBe('reduced')->and($byId->isDefault)->toBeFalse();

    expect($this->directory->findByCode('reduced')->id)->toBe($reduced->id)
        ->and($this->directory->find(999999))->toBeNull()
        ->and($this->directory->findByCode('nope'))->toBeNull();
});

it('returns the default class and localized select options for active classes only', function () {
    expect($this->directory->default()->code)->toBe('standard')->and($this->directory->default()->isDefault)->toBeTrue();

    app()->setLocale('ru');
    TaxClass::where('code', 'exempt')->update(['is_active' => false]);

    $options = $this->directory->options();
    expect($options)->toHaveCount(4)
        ->and($options[TaxClass::where('code', 'standard')->value('id')])->toBe('Стандартная ставка')
        ->and($this->directory->findByCode('exempt'))->toBeNull();

    app()->setLocale('en');
    expect($this->directory->options()[TaxClass::where('code', 'zero')->value('id')])->toBe('Zero rate');
});

it('returns null as the default when none is configured', function () {
    TaxClass::query()->update(['is_default' => false]);

    expect($this->directory->default())->toBeNull();
});

it('keeps exactly one default class', function () {
    TaxClass::where('code', 'reduced')->first()->update(['is_default' => true]);

    expect(TaxClass::where('is_default', true)->pluck('code')->all())->toBe(['reduced']);
});
