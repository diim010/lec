<?php

use Carbon\CarbonImmutable;
use Modules\Core\Domain\Address\Address;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Tax\Application\Data\AppliedTax;
use Modules\Tax\Application\Data\TaxableDocument;
use Modules\Tax\Application\Data\TaxableLine;
use Modules\Tax\Application\Data\TaxCustomerData;
use Modules\Tax\Application\Data\TaxResult;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Contracts\TaxCalculator;
use Modules\Tax\Domain\Enums\TaxCustomerType;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Modules\Tax\Domain\Enums\TaxRuleType;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxExemptionCertificate;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;

beforeEach(function () {
    $this->seed(TaxSeeder::class);

    $this->ctx = new CommerceContext(locale: 'en', currency: 'EUR');

    /**
     * @param  list<array{0: string, 1: int, 2?: string, 3?: int}>  $lines  [key, minor, class, discountMinor]
     */
    $this->calc = function (
        TaxMode $mode,
        array $lines,
        string $destination = 'DE',
        string $currency = 'EUR',
        ?TaxCustomerData $customer = null,
        ?string $origin = null,
        ?int $shipping = null,
        ?int $documentDiscount = null,
        string $date = '2026-10-07',
        ?string $postcode = null,
        ?string $region = null,
    ): TaxResult {
        $m = fn (int $minor): Money => Money::ofMinor($minor, $currency);

        $doc = new TaxableDocument(
            priceMode: $mode,
            currency: $currency,
            lines: array_map(fn (array $l): TaxableLine => new TaxableLine($l[0], $l[2] ?? 'standard', $m($l[1]), isset($l[3]) ? $m($l[3]) : null), $lines),
            customer: $customer ?? new TaxCustomerData,
            destination: new Address($destination, postcode: $postcode, regionCode: $region),
            date: CarbonImmutable::parse($date),
            shipping: $shipping === null ? null : new TaxableLine('ship', 'shipping', $m($shipping)),
            origin: $origin === null ? null : new Address($origin),
            documentDiscount: $documentDiscount === null ? null : $m($documentDiscount),
        );

        return app(TaxCalculator::class)->calculate($doc, $this->ctx);
    };

    $this->business = fn (TaxIdStatus $status = TaxIdStatus::Valid, ?int $customerId = null) => new TaxCustomerData(TaxCustomerType::Business, 'DE123456789', $status, customerId: $customerId);
});

it('calculates tax-inclusive B2C prices (RU 20 %): net + tax = gross', function () {
    $r = ($this->calc)(TaxMode::Inclusive, [['a', 12000]], 'RU', 'RUB');

    expect($r->netTotal->minor)->toBe(10000)
        ->and($r->taxTotal->minor)->toBe(2000)
        ->and($r->grossTotal->minor)->toBe(12000)
        ->and($r->lines['a']->taxes)->toHaveCount(1)
        ->and($r->lines['a']->taxes[0]->code)->toBe('RU_VAT_20')
        ->and($r->lines['a']->taxes[0]->rate)->toBe('20.0000')
        ->and($r->lines['a']->taxes[0]->base->minor)->toBe(10000)
        ->and($r->reverseCharge)->toBeFalse()
        ->and($r->legalNotes)->toBe([]);
});

it('calculates tax-exclusive prices (DE 19 %) and reduced class (7 %)', function () {
    $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000], ['b', 10000, 'reduced']]);

    expect($r->lines['a']->tax->minor)->toBe(1900)
        ->and($r->lines['b']->tax->minor)->toBe(700)
        ->and($r->netTotal->minor)->toBe(20000)
        ->and($r->taxTotal->minor)->toBe(2600)
        ->and($r->grossTotal->minor)->toBe(22600)
        ->and(collect($r->summary)->map(fn ($s) => [$s->rate, $s->base->minor, $s->amount->minor])->all())
        ->toBe([['19.0000', 10000, 1900], ['7.0000', 10000, 700]]);
});

it('derives net from inclusive gross for reduced rates and keeps the remainder in the tax', function () {
    $r = ($this->calc)(TaxMode::Inclusive, [['a', 10700, 'reduced'], ['b', 999]]);

    expect($r->lines['a']->net->minor)->toBe(10000)->and($r->lines['a']->tax->minor)->toBe(700)
        // 999 / 1.19 = 839.49 -> 839, tax 160
        ->and($r->lines['b']->net->minor)->toBe(839)->and($r->lines['b']->tax->minor)->toBe(160)
        ->and($r->lines['b']->gross->minor)->toBe(999);
});

it('treats zero-rated classes as 0 % and exempt classes as outside the tax base', function () {
    $r = ($this->calc)(TaxMode::Exclusive, [['z', 5000, 'zero'], ['e', 5000, 'exempt']]);

    expect($r->lines['z']->tax->minor)->toBe(0)
        ->and($r->lines['z']->taxes[0]->rate)->toBe('0.0000')
        ->and($r->lines['e']->taxes)->toBe([])
        ->and($r->grossTotal->minor)->toBe(10000);
});

it('taxes shipping as its own line and does not discount it', function () {
    $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], shipping: 1000, documentDiscount: 2000);

    expect($r->lines['a']->net->minor)->toBe(8000)->and($r->lines['a']->tax->minor)->toBe(1520)
        ->and($r->lines['ship']->net->minor)->toBe(1000)->and($r->lines['ship']->tax->minor)->toBe(190)
        ->and($r->taxTotal->minor)->toBe(1710);
});

it('allocates a document discount across lines proportionally without losing a cent', function () {
    $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000], ['b', 5000], ['c', 5001]], documentDiscount: 1501);

    $nets = collect($r->lines)->map(fn ($l) => $l->net->minor)->values()->all();
    expect(array_sum($nets))->toBe(20001 - 1501)->and($r->netTotal->minor)->toBe(18500);

    // line-level discount field is applied too
    $r2 = ($this->calc)(TaxMode::Exclusive, [['a', 10000, 'standard', 1000]]);
    expect($r2->lines['a']->net->minor)->toBe(9000)->and($r2->lines['a']->tax->minor)->toBe(1710);
});

it('applies a discount to inclusive prices before extracting tax', function () {
    $r = ($this->calc)(TaxMode::Inclusive, [['a', 12000]], 'RU', 'RUB', documentDiscount: 2000);

    expect($r->grossTotal->minor)->toBe(10000)->and($r->netTotal->minor)->toBe(8333)->and($r->taxTotal->minor)->toBe(1667);
});

it('rounds per line by default and per document when configured', function () {
    $lines = [['a', 50], ['b', 50], ['c', 50]];

    $perLine = ($this->calc)(TaxMode::Exclusive, $lines);
    expect($perLine->taxTotal->minor)->toBe(30); // round(9.5) x 3

    config(['tax.rounding' => 'per_document']);
    $perDocument = ($this->calc)(TaxMode::Exclusive, $lines);

    expect($perDocument->taxTotal->minor)->toBe(29) // round(28.5)
        ->and(collect($perDocument->lines)->sum(fn ($l) => $l->tax->minor))->toBe(29)
        ->and(collect($perDocument->lines)->map(fn ($l) => $l->tax->minor)->all())->toBe(['a' => 10, 'b' => 10, 'c' => 9])
        ->and($perDocument->grossTotal->minor)->toBe(179);
});

it('rounds inclusive prices per line vs per document differently but always sums exactly', function () {
    $lines = [['a', 50], ['b', 50], ['c', 50]];

    $perLine = ($this->calc)(TaxMode::Inclusive, $lines, 'RU', 'RUB');
    expect($perLine->taxTotal->minor)->toBe(24)->and($perLine->netTotal->minor)->toBe(126);

    config(['tax.rounding' => 'per_document']);
    $perDocument = ($this->calc)(TaxMode::Inclusive, $lines, 'RU', 'RUB');

    expect($perDocument->taxTotal->minor)->toBe(25)->and($perDocument->netTotal->minor)->toBe(125)
        ->and($perDocument->grossTotal->minor)->toBe(150)
        ->and(collect($perDocument->lines)->every(fn ($l) => $l->net->plus($l->tax)->equals($l->gross)))->toBeTrue();
});

it('applies compound taxes by priority (GST + QST style) in both price modes', function () {
    $zone = TaxZone::create(['code' => 'CA-QC', 'name' => ['en' => 'Quebec'], 'priority' => 5]);
    $zone->members()->create(['country_code' => 'CA', 'region_code' => 'QC']);
    $standard = TaxClass::where('code', 'standard')->first();
    TaxRate::create(['zone_id' => $zone->id, 'class_id' => $standard->id, 'code' => 'CA_GST', 'name' => ['en' => 'GST'], 'rate' => '5', 'priority' => 0, 'valid_from' => '2020-01-01']);
    TaxRate::create(['zone_id' => $zone->id, 'class_id' => $standard->id, 'code' => 'CA_QST', 'name' => ['en' => 'QST'], 'rate' => '9.975', 'is_compound' => true, 'priority' => 1, 'valid_from' => '2020-01-01']);

    $ex = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'CA', 'CAD', region: 'QC');
    expect($ex->lines['a']->taxes[0]->amount->minor)->toBe(500)
        ->and($ex->lines['a']->taxes[1]->base->minor)->toBe(10500)
        ->and($ex->lines['a']->taxes[1]->amount->minor)->toBe(1047) // 10 500 x 9.975 % = 1047.375
        ->and($ex->grossTotal->minor)->toBe(11547);

    $in = ($this->calc)(TaxMode::Inclusive, [['a', 11547]], 'CA', 'CAD', region: 'QC');
    expect($in->netTotal->minor)->toBe(10000)->and($in->taxTotal->minor)->toBe(1547)->and($in->grossTotal->minor)->toBe(11547);
});

describe('reverse charge', function () {
    it('zeroes tax for EU B2B with a valid tax id when seller and buyer are in different EU countries', function () {
        $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'FR', customer: ($this->business)(), origin: 'DE');

        expect($r->reverseCharge)->toBeTrue()
            ->and($r->taxTotal->minor)->toBe(0)
            ->and($r->grossTotal->minor)->toBe(10000)
            ->and($r->lines['a']->taxes[0]->reverseCharge)->toBeTrue()
            ->and($r->lines['a']->taxes[0]->rate)->toBe('0.0000')
            ->and($r->lines['a']->taxes[0]->ruleId)->not->toBeNull()
            ->and($r->legalNotes[0]['en'])->toContain('Reverse charge')
            ->and($r->summary[0]->reverseCharge)->toBeTrue();
    });

    it('never trusts a bare valid status: a non-empty tax id and an origin country are required', function (?string $taxId, ?string $origin) {
        $customer = new TaxCustomerData(TaxCustomerType::Business, $taxId, TaxIdStatus::Valid);
        $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'FR', customer: $customer, origin: $origin);

        expect($r->reverseCharge)->toBeFalse()->and($r->taxTotal->minor)->toBe(2000);
    })->with([
        'no tax id' => [null, 'DE'],
        'blank tax id' => ['   ', 'DE'],
        'empty tax id' => ['', 'DE'],
        'no origin' => ['DE123456789', null],
    ]);

    it('removes the embedded VAT from tax-inclusive prices', function () {
        $r = ($this->calc)(TaxMode::Inclusive, [['a', 12000]], 'FR', customer: ($this->business)(), origin: 'DE');

        expect($r->netTotal->minor)->toBe(10000)->and($r->grossTotal->minor)->toBe(10000)->and($r->taxTotal->minor)->toBe(0);
    });

    it('does not apply to consumers, unverified ids, domestic sales or non-EU buyers', function (TaxCustomerData $customer, string $destination, string $origin) {
        $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], $destination, customer: $customer, origin: $origin);

        expect($r->reverseCharge)->toBeFalse()->and($r->taxTotal->minor)->toBeGreaterThan(0)->and($r->legalNotes)->toBe([]);
    })->with([
        'consumer' => [fn () => new TaxCustomerData(TaxCustomerType::Person, null, null), 'FR', 'DE'],
        'invalid id' => [fn () => new TaxCustomerData(TaxCustomerType::Business, 'DE1', TaxIdStatus::Invalid), 'FR', 'DE'],
        'not checked' => [fn () => new TaxCustomerData(TaxCustomerType::Business, 'DE1', null), 'FR', 'DE'],
        'domestic' => [fn () => new TaxCustomerData(TaxCustomerType::Business, 'DE1', TaxIdStatus::Valid), 'DE', 'DE'],
    ]);

    it('does not apply when the buyer is outside the EU', function () {
        $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'RU', 'EUR', customer: ($this->business)(), origin: 'DE');

        expect($r->reverseCharge)->toBeFalse()->and($r->taxTotal->minor)->toBe(2000);
    });

    it('needs the seller country; ignores inactive rules', function () {
        $noOrigin = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'FR', customer: ($this->business)());
        expect($noOrigin->reverseCharge)->toBeFalse();

        TaxRule::query()->update(['is_active' => false]);
        $inactive = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'FR', customer: ($this->business)(), origin: 'DE');
        expect($inactive->reverseCharge)->toBeFalse()->and($inactive->taxTotal->minor)->toBe(2000);
    });

    it('leaves zero-rated and exempt lines unflagged', function () {
        $r = ($this->calc)(TaxMode::Exclusive, [['z', 5000, 'zero'], ['e', 5000, 'exempt']], 'FR', customer: ($this->business)(), origin: 'DE');

        expect($r->reverseCharge)->toBeFalse();
    });
});

it('applies an exemption rule backed by an approved certificate only', function () {
    TaxRule::create([
        'name' => 'Certificate exemption', 'type' => TaxRuleType::Exemption, 'priority' => 5,
        'conditions' => ['has_exemption_certificate' => true], 'action' => ['rate' => '0'],
        'legal_note' => ['en' => 'Exempt per certificate'],
    ]);
    $customer = ($this->business)(TaxIdStatus::Unavailable, customerId: 77);

    $without = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'DE', customer: $customer);
    expect($without->taxTotal->minor)->toBe(1900);

    $certificate = TaxExemptionCertificate::create([
        'subject_type' => 'customer', 'subject_id' => 77, 'number' => 'EX-1', 'valid_from' => '2026-01-01', 'status' => 'pending',
    ]);
    expect(($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'DE', customer: $customer)->taxTotal->minor)->toBe(1900);

    $certificate->update(['status' => 'approved']);
    $with = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'DE', customer: $customer);
    expect($with->taxTotal->minor)->toBe(0)->and($with->reverseCharge)->toBeFalse()->and($with->legalNotes)->toBe([['en' => 'Exempt per certificate']]);

    // other customers stay taxed
    expect(($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'DE', customer: ($this->business)(TaxIdStatus::Unavailable, customerId: 78))->taxTotal->minor)->toBe(1900);
});

it('lets a rate_override rule replace the rate and respects stop_processing and priority', function () {
    TaxRule::create([
        'name' => 'Books 5 %', 'type' => TaxRuleType::RateOverride, 'priority' => 1, 'stop_processing' => true,
        'conditions' => ['class_codes' => ['reduced']], 'action' => ['rate' => '5'],
    ]);
    TaxRule::create([
        'name' => 'Never reached', 'type' => TaxRuleType::RateOverride, 'priority' => 2,
        'conditions' => ['class_codes' => ['reduced']], 'action' => ['rate' => '1'],
    ]);

    $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000, 'reduced'], ['b', 10000]]);

    expect($r->lines['a']->taxes[0]->rate)->toBe('5.0000')->and($r->lines['a']->taxes[0]->rateId)->toBeNull()
        ->and($r->lines['a']->tax->minor)->toBe(500)
        ->and($r->lines['b']->tax->minor)->toBe(1900);
});

it('applies an export_zero rule for buyers outside the EU', function () {
    TaxRule::create([
        'name' => 'Export', 'type' => TaxRuleType::ExportZero, 'priority' => 3,
        'conditions' => ['buyer_outside' => 'EU', 'seller_country_ne_buyer' => true], 'action' => ['rate' => '0'],
    ]);

    $export = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'RU', 'EUR', origin: 'DE');
    expect($export->taxTotal->minor)->toBe(0)->and($export->reverseCharge)->toBeFalse();

    $domestic = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'FR', origin: 'DE');
    expect($domestic->taxTotal->minor)->toBe(2000);
});

it('picks the rate valid on the document date', function () {
    $de = TaxZone::where('code', 'DE')->first();
    $standard = TaxClass::where('code', 'standard')->first();
    // DE 16 % applied from mid-2020 until 2021 — insert a historical period before the seeded 19 %
    TaxRate::create(['zone_id' => $de->id, 'class_id' => $standard->id, 'code' => 'DE_VAT_16_2020', 'name' => ['en' => 'VAT 16 %'], 'rate' => '16', 'valid_from' => '2020-07-01', 'valid_to' => '2021-01-01']);

    expect(($this->calc)(TaxMode::Exclusive, [['a', 10000]], date: '2020-09-15')->taxTotal->minor)->toBe(1600)
        ->and(($this->calc)(TaxMode::Exclusive, [['a', 10000]], date: '2021-01-01')->taxTotal->minor)->toBe(1900)
        ->and(($this->calc)(TaxMode::Exclusive, [['a', 10000]], date: '2019-01-01')->taxTotal->minor)->toBe(0);
});

it('uses the most specific zone that defines the class and falls back to broader zones', function () {
    $standard = TaxClass::where('code', 'standard')->first();
    $region = TaxZone::create(['code' => 'RU-SPE', 'name' => ['en' => 'Special region'], 'priority' => 0]);
    $region->members()->create(['country_code' => 'RU', 'postcode_pattern' => '190000-199999']);
    TaxRate::create(['zone_id' => $region->id, 'class_id' => $standard->id, 'code' => 'RU_SPE_18', 'name' => ['en' => 'Special'], 'rate' => '18', 'valid_from' => '2019-01-01']);

    // postcode in range -> special zone for standard goods, but reduced falls back to the country zone
    $r = ($this->calc)(TaxMode::Exclusive, [['a', 10000], ['b', 10000, 'reduced']], 'RU', 'RUB', postcode: '191002');
    expect($r->lines['a']->taxes[0]->code)->toBe('RU_SPE_18')->and($r->lines['b']->taxes[0]->code)->toBe('RU_VAT_10');

    $elsewhere = ($this->calc)(TaxMode::Exclusive, [['a', 10000]], 'RU', 'RUB', postcode: '101000');
    expect($elsewhere->lines['a']->taxes[0]->code)->toBe('RU_VAT_20');
});

it('returns an untaxed result when no zone covers the destination', function () {
    $r = ($this->calc)(TaxMode::Inclusive, [['a', 10000]], 'JP', 'JPY');

    expect($r->taxTotal->minor)->toBe(0)->and($r->grossTotal->minor)->toBe(10000)->and($r->lines['a']->taxes)->toBe([]);
});

it('rejects unknown tax classes and duplicate line keys', function () {
    expect(fn () => ($this->calc)(TaxMode::Exclusive, [['a', 100, 'nope']]))->toThrow(DomainRuleViolation::class);
    expect(fn () => ($this->calc)(TaxMode::Exclusive, [['a', 100], ['a', 200]]))->toThrow(InvalidArgumentException::class);
});

it('serialises applied taxes as a reproducible snapshot', function () {
    $r = ($this->calc)(TaxMode::Inclusive, [['a', 12000]], 'RU', 'RUB');
    $snapshot = $r->lines['a']->snapshot();

    expect($snapshot[0])->toMatchArray([
        'code' => 'RU_VAT_20', 'rate' => '20.0000', 'compound' => false, 'base_amount' => '10000', 'tax_amount' => '2000', 'rule_id' => null, 'reverse_charge' => false,
    ])->and($snapshot[0]['name']['ru'])->toBe('НДС 20%');

    $restored = AppliedTax::fromSnapshot($snapshot[0], 'RUB');
    expect($restored->amount->minor)->toBe(2000)->and($restored->toSnapshot())->toBe($snapshot[0]);
});

it('always sums exactly, whatever the amounts, modes and rounding strategy', function (TaxMode $mode, string $strategy) {
    config(['tax.rounding' => $strategy]);
    mt_srand(42);

    for ($i = 0; $i < 25; $i++) {
        $lines = [];
        $gross = 0;
        foreach (range(1, mt_rand(1, 6)) as $n) {
            $amount = mt_rand(1, 99999);
            $lines[] = ["l{$n}", $amount, ['standard', 'reduced', 'zero', 'exempt'][mt_rand(0, 3)]];
            $gross += $amount;
        }
        $discount = mt_rand(0, 1) ? mt_rand(0, $gross) : null;

        $r = ($this->calc)($mode, $lines, 'FR', shipping: mt_rand(0, 2000), documentDiscount: $discount);

        expect(collect($r->lines)->sum(fn ($l) => $l->net->minor))->toBe($r->netTotal->minor)
            ->and(collect($r->lines)->sum(fn ($l) => $l->tax->minor))->toBe($r->taxTotal->minor)
            ->and($r->netTotal->plus($r->taxTotal)->minor)->toBe($r->grossTotal->minor)
            ->and(collect($r->lines)->every(fn ($l) => $l->net->plus($l->tax)->equals($l->gross)))->toBeTrue()
            ->and(collect($r->summary)->sum(fn ($s) => $s->amount->minor))->toBe($r->taxTotal->minor);
    }
})->with([
    'exclusive per line' => [TaxMode::Exclusive, 'per_line'],
    'exclusive per document' => [TaxMode::Exclusive, 'per_document'],
    'inclusive per line' => [TaxMode::Inclusive, 'per_line'],
    'inclusive per document' => [TaxMode::Inclusive, 'per_document'],
]);

it('keeps inclusive gross equal to the discounted input in every strategy', function (string $strategy) {
    config(['tax.rounding' => $strategy]);

    $r = ($this->calc)(TaxMode::Inclusive, [['a', 1999], ['b', 2499, 'reduced'], ['c', 333]], 'DE', documentDiscount: 500);

    expect($r->grossTotal->minor)->toBe(1999 + 2499 + 333 - 500);
})->with(['per_line', 'per_document']);
