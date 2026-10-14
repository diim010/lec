<?php

use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Domain\Models\TaxZoneMember;

it('seeds classes, zones, rates and the EU reverse-charge rule idempotently', function () {
    $this->seed(TaxSeeder::class);
    $counts = [TaxClass::count(), TaxZone::count(), TaxZoneMember::count(), TaxRate::count(), TaxRule::count()];

    $this->seed(TaxSeeder::class);

    expect([TaxClass::count(), TaxZone::count(), TaxZoneMember::count(), TaxRate::count(), TaxRule::count()])->toBe($counts)
        ->and(TaxClass::pluck('code')->sort()->values()->all())->toBe(['exempt', 'reduced', 'shipping', 'standard', 'zero'])
        ->and(TaxClass::where('is_default', true)->pluck('code')->all())->toBe(['standard'])
        ->and(TaxRate::where('code', 'RU_VAT_20')->value('rate'))->toBe('20.0000')
        ->and(TaxRate::where('code', 'RU_VAT_10')->value('rate'))->toBe('10.0000')
        ->and(TaxRate::where('code', 'DE_VAT_19')->exists())->toBeTrue()
        ->and(TaxRate::where('code', 'DE_VAT_7')->exists())->toBeTrue()
        ->and(TaxRate::where('code', 'FR_VAT_5_5')->value('rate'))->toBe('5.5000')
        ->and(TaxRule::sole()->type->value)->toBe('reverse_charge')
        ->and(TaxRule::sole()->conditions['both_in'])->toBe('EU');
});

it('is picked up by the root DatabaseSeeder through module discovery', function () {
    $this->seed();

    expect(TaxRate::where('code', 'RU_VAT_20')->exists())->toBeTrue();
});
