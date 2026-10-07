<?php

use Modules\Core\Domain\Money\Money;

it('parses decimals into minor units with half-up rounding', function () {
    expect(Money::of('19.99', 'EUR')->minor)->toBe(1999)
        ->and(Money::of('0.005', 'EUR')->minor)->toBe(1)
        ->and(Money::of('100', 'JPY')->minor)->toBe(100)
        ->and(Money::of('1.2345', 'KWD')->minor)->toBe(1235); // 3 decimals
});

it('adds and subtracts in the same currency only', function () {
    $a = Money::of('10.00', 'RUB');
    expect($a->plus(Money::of('5.50', 'RUB'))->decimal())->toBe('15.50')
        ->and($a->minus(Money::of('15', 'RUB'))->isNegative())->toBeTrue();

    $a->plus(Money::of('1', 'USD'));
})->throws(InvalidArgumentException::class, 'Currency mismatch');

it('computes percentages without float drift', function () {
    expect(Money::of('99.99', 'EUR')->percentage('20')->decimal())->toBe('20.00')
        ->and(Money::of('0.10', 'EUR')->multipliedBy(3)->decimal())->toBe('0.30');
});

it('allocates without losing a minor unit', function (string $amount, array $ratios) {
    $total = Money::of($amount, 'EUR');
    $parts = $total->allocate($ratios);

    expect(array_sum(array_map(fn (Money $m) => $m->minor, $parts)))->toBe($total->minor);
})->with([
    ['100.00', [1, 1, 1]],
    ['0.01', [1, 1]],
    ['1999.99', [3, 7]],
    ['10.00', [1, 2, 3, 4, 5, 6, 7]],
]);

it('serializes for the API with amount as string', function () {
    $json = json_decode(json_encode(Money::of('1234.5', 'EUR')), true);

    expect($json)->toMatchArray(['amount' => '123450', 'currency' => 'EUR'])
        ->and($json['formatted'])->toBeString();
});

it('supports custom non-ISO currencies such as loyalty points', function () {
    expect(Money::ofMinor(150, 'PTS', 0)->plus(Money::ofMinor(50, 'PTS', 0))->minor)->toBe(200);
});
