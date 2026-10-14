<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\Tax\Domain\Contracts\TaxIdValidator;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Modules\Tax\Infrastructure\NullTaxIdValidator;
use Modules\Tax\Infrastructure\ViesTaxIdValidator;

it('binds the null validator unless VIES is enabled', function () {
    expect(app(TaxIdValidator::class))->toBeInstanceOf(NullTaxIdValidator::class)
        ->and(app(TaxIdValidator::class)->validate('DE', 'DE123456789')->status)->toBe(TaxIdStatus::Unavailable);

    config(['tax.vies.enabled' => true]);
    expect(app(TaxIdValidator::class))->toBeInstanceOf(ViesTaxIdValidator::class);
});

it('maps VIES answers to valid, invalid and unavailable', function () {
    Http::fake([
        '*/ms/DE/vat/111111111' => Http::response(['isValid' => true, 'userError' => 'VALID', 'name' => 'ACME GmbH', 'address' => "Berlin\nGermany"]),
        '*/ms/DE/vat/222222222' => Http::response(['isValid' => false, 'userError' => 'INVALID', 'name' => '---', 'address' => '---']),
        '*/ms/DE/vat/333333333' => Http::response(['userError' => 'MS_UNAVAILABLE']),
        '*/ms/DE/vat/444444444' => Http::response('', 503),
        '*/ms/EL/vat/555555555' => Http::response(['isValid' => true, 'userError' => 'VALID']),
    ]);
    $vies = new ViesTaxIdValidator;

    $valid = $vies->validate('de', 'DE 111.111.111');
    expect($valid->status)->toBe(TaxIdStatus::Valid)->and($valid->name)->toBe('ACME GmbH');

    $invalid = $vies->validate('DE', '222222222');
    expect($invalid->status)->toBe(TaxIdStatus::Invalid)->and($invalid->name)->toBeNull();

    expect($vies->validate('DE', '333333333')->status)->toBe(TaxIdStatus::Unavailable)
        ->and($vies->validate('DE', '444444444')->status)->toBe(TaxIdStatus::Unavailable)
        ->and($vies->validate('GR', 'EL555555555')->status)->toBe(TaxIdStatus::Valid)
        ->and($vies->validate('DE', 'DE')->status)->toBe(TaxIdStatus::Invalid);
});

it('reports unavailable when the connection fails', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect((new ViesTaxIdValidator)->validate('DE', '123456789')->status)->toBe(TaxIdStatus::Unavailable);
});
