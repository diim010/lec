<?php

use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Tax\Application\Calculation\EffectiveRate;
use Modules\Tax\Application\Calculation\TaxMath;
use Modules\Tax\Domain\ValueObjects\PostcodePattern;

$rate = fn (string $rate, bool $compound = false, ?string $list = null) => new EffectiveRate(null, 'r'.$rate, [], $rate, $list ?? $rate, $compound);

it('computes exclusive tax with half-up rounding', function () use ($rate) {
    $r = TaxMath::compute(TaxMode::Exclusive, 1999, [$rate('19.0000')]);

    // 1999 x 19 % = 379.81
    expect($r['net'])->toBe(1999)->and($r['tax'])->toBe(380)->and($r['gross'])->toBe(2379);
});

it('extracts inclusive tax so that net + tax is exactly gross', function (int $gross) use ($rate) {
    $r = TaxMath::compute(TaxMode::Inclusive, $gross, [$rate('20.0000')]);

    expect($r['net'] + $r['tax'])->toBe($gross)->and($r['gross'])->toBe($gross);
})->with([1, 2, 3, 99, 100, 119, 120, 121, 999, 12345, 99999]);

it('handles compound rates on top of earlier taxes', function () use ($rate) {
    $r = TaxMath::compute(TaxMode::Exclusive, 10000, [$rate('5.0000'), $rate('9.9750', true)]);

    expect(array_column($r['parts'], 'base'))->toBe([10000, 10500])
        ->and(array_column($r['parts'], 'tax'))->toBe([500, 1047])
        ->and($r['gross'])->toBe(11547);
});

it('does not compound non-compound rates', function () use ($rate) {
    $r = TaxMath::compute(TaxMode::Exclusive, 10000, [$rate('5.0000'), $rate('10.0000')]);

    expect(array_column($r['parts'], 'tax'))->toBe([500, 1000]);
});

it('strips the listed rate from an inclusive price when a rule zeroes the charge', function () use ($rate) {
    $r = TaxMath::compute(TaxMode::Inclusive, 11900, [$rate('0.0000', false, '19.0000')]);

    expect($r['net'])->toBe(10000)->and($r['tax'])->toBe(0)->and($r['gross'])->toBe(10000);
});

it('returns the amount untouched without rates', function () {
    expect(TaxMath::compute(TaxMode::Inclusive, 500, []))->toBe(['net' => 500, 'tax' => 0, 'gross' => 500, 'parts' => []]);
});

it('matches postcode patterns: prefix, wildcard, range, lists and exact codes', function (string $pattern, string $postcode, bool $expected) {
    expect(PostcodePattern::matches($pattern, $postcode))->toBe($expected);
})->with([
    ['75*', '75001', true],
    ['75*', '76001', false],
    ['75*', '7', false],
    ['190000-199999', '191002', true],
    ['190000-199999', '190000', true],
    ['190000-199999', '199999', true],
    ['190000-199999', '200000', false],
    ['190000-199999', '19100', false],
    ['10115', '10115', true],
    ['10115', '10116', false],
    ['75*, 77*', '77123', true],
    ['SW1?', 'sw1a', true],
    ['AB10-AB20', 'AB15', true],
    ['AB10-AB20', 'AB25', false],
    ['75*', '', false],
]);
