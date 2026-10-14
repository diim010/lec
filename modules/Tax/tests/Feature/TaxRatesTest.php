<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Tax\Application\Actions\BuildRateMatrix;
use Modules\Tax\Application\Actions\SaveTaxRate;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxZone;

beforeEach(function () {
    $this->seed(TaxSeeder::class);
    $this->zone = TaxZone::where('code', 'DE')->first();
    $this->class = TaxClass::where('code', 'reduced')->first();
    $this->rate = fn (array $attrs) => TaxRate::create([
        'zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'name' => ['en' => 'x'], 'rate' => '7',
        ...$attrs,
    ]);
});

it('rejects overlapping periods for the same zone, class and priority at the database level', function () {
    // seeded: DE reduced 7 % from 2021-01-01, open-ended
    expect(fn () => ($this->rate)(['code' => 'X1', 'valid_from' => '2026-01-01', 'valid_to' => '2026-06-01']))
        ->toThrow(QueryException::class, 'tax_rates_no_overlap');
});

it('allows adjacent periods, other priorities and other classes', function () {
    TaxRate::query()->where('zone_id', $this->zone->id)->where('class_id', $this->class->id)->update(['valid_to' => '2030-01-01']);

    ($this->rate)(['code' => 'ADJ', 'valid_from' => '2030-01-01']);                                      // [2030-01-01, ∞) touches [.., 2030-01-01)
    ($this->rate)(['code' => 'COMPOUND', 'valid_from' => '2021-01-01', 'priority' => 1, 'is_compound' => true]);

    expect(TaxRate::query()->where('zone_id', $this->zone->id)->where('class_id', $this->class->id)->count())->toBe(3);
});

it('enforces the rate range and period order in the database', function () {
    expect(fn () => ($this->rate)(['code' => 'BAD1', 'rate' => '100.5', 'valid_from' => '2000-01-01', 'valid_to' => '2000-02-01']))->toThrow(QueryException::class);
    expect(fn () => ($this->rate)(['code' => 'BAD2', 'valid_from' => '2000-03-01', 'valid_to' => '2000-02-01']))->toThrow(QueryException::class);
});

it('turns an overlap into a 409 rule violation through SaveTaxRate', function () {
    $attempt = fn () => SaveTaxRate::make()->handle(null, [
        'zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'rate' => '8', 'valid_from' => '2026-01-01', 'valid_to' => '2026-06-01',
    ]);

    expect($attempt)->toThrow(DomainRuleViolation::class);

    try {
        $attempt();
    } catch (DomainRuleViolation $e) {
        expect($e->status)->toBe(409)->and($e->type)->toBe('tax-rate-overlap');
    }
    // the connection is still usable after the failed statement
    expect(TaxRate::query()->count())->toBeGreaterThan(0);
});

it('closes the predecessor when a rate change starts mid-period', function () {
    $new = SaveTaxRate::make()->handle(null, [
        'zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'rate' => '8', 'valid_from' => '2027-01-01',
    ], closePredecessor: true);

    $old = TaxRate::where('code', 'DE_VAT_7')->sole();

    expect($old->valid_to->toDateString())->toBe('2027-01-01')
        ->and($new->valid_from->toDateString())->toBe('2027-01-01')
        ->and($new->valid_to)->toBeNull()
        ->and($new->code)->toBe('DE_REDUCED_8')
        ->and($new->getTranslation('name', 'ru'))->toBe('Налог 8%');
});

it('generates unique codes and validates the period', function () {
    $a = SaveTaxRate::make()->handle(null, ['zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'rate' => '7', 'valid_from' => '2018-01-01', 'valid_to' => '2019-01-01']);
    $b = SaveTaxRate::make()->handle(null, ['zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'rate' => '7', 'valid_from' => '2019-01-01', 'valid_to' => '2020-01-01']);

    expect($a->code)->toBe('DE_REDUCED_7')->and($b->code)->toBe('DE_REDUCED_7_20190101');

    expect(fn () => SaveTaxRate::make()->handle(null, ['zone_id' => $this->zone->id, 'class_id' => $this->class->id, 'rate' => '7', 'valid_from' => '2010-01-01', 'valid_to' => '2010-01-01']))
        ->toThrow(DomainRuleViolation::class);
});

it('selects the rates active on a date', function () {
    $at = fn (string $date) => TaxRate::query()->where('zone_id', $this->zone->id)->activeAt(CarbonImmutable::parse($date))->pluck('code')->sort()->values()->all();

    expect($at('2020-12-31'))->toBe([])
        ->and($at('2021-01-01'))->toContain('DE_VAT_19', 'DE_VAT_7');
});

it('builds the zone x class matrix with current and upcoming rates', function () {
    SaveTaxRate::make()->handle(null, ['zone_id' => $this->zone->id, 'class_id' => TaxClass::where('code', 'standard')->value('id'), 'rate' => '21', 'valid_from' => '2030-01-01'], closePredecessor: true);

    $matrix = BuildRateMatrix::make()->handle(CarbonImmutable::parse('2026-10-07'));
    $de = collect($matrix['zones'])->firstWhere('code', 'DE');
    $standardId = collect($matrix['classes'])->firstWhere('code', 'standard')['id'];
    $exemptId = collect($matrix['classes'])->firstWhere('code', 'exempt')['id'];

    expect(collect($matrix['zones'])->pluck('code')->all())->toContain('RU', 'DE', 'FR')
        ->and(collect($matrix['classes'])->pluck('code')->all())->toContain('standard', 'exempt')
        ->and($de['cells'][$standardId]['current'][0]['rate'])->toBe('19.0000')
        ->and($de['cells'][$standardId]['upcoming']['rate'])->toBe('21.0000')
        ->and($de['cells'][$standardId]['upcoming']['valid_from'])->toBe('2030-01-01')
        ->and($de['cells'][$standardId]['history'])->toHaveCount(2)
        ->and($de['cells'][$exemptId]['current'])->toBe([])
        ->and($de['members'])->toBe(['DE']);

    $filtered = BuildRateMatrix::make()->handle(CarbonImmutable::parse('2026-10-07'), 'germany');
    expect(collect($filtered['zones'])->pluck('code')->all())->toBe(['DE']);
});
