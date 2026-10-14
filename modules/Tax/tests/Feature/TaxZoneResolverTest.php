<?php

use Modules\Core\Domain\Address\Address;
use Modules\Tax\Domain\Contracts\TaxZoneResolver;
use Modules\Tax\Domain\Models\TaxZone;

beforeEach(function () {
    $this->zone = function (string $code, array $members, int $priority = 0, bool $active = true): TaxZone {
        $zone = TaxZone::create(['code' => $code, 'name' => ['en' => $code], 'priority' => $priority, 'is_active' => $active]);
        $zone->members()->createMany($members);

        return $zone;
    };

    $this->resolve = fn (Address $a): array => array_map(fn ($z) => $z->code, app(TaxZoneResolver::class)->resolve($a));
});

it('orders zones by specificity: postcode, then region, then country', function () {
    ($this->zone)('US', [['country_code' => 'US']]);
    ($this->zone)('US-CA', [['country_code' => 'US', 'region_code' => 'CA']]);
    ($this->zone)('US-CA-LA', [['country_code' => 'US', 'region_code' => 'CA', 'postcode_pattern' => '900*']]);
    ($this->zone)('US-ZIP', [['country_code' => 'US', 'postcode_pattern' => '90*']]);

    expect(($this->resolve)(new Address('US', postcode: '90012', regionCode: 'CA')))->toBe(['US-CA-LA', 'US-ZIP', 'US-CA', 'US'])
        ->and(($this->resolve)(new Address('US', postcode: '10001', regionCode: 'NY')))->toBe(['US'])
        ->and(($this->resolve)(new Address('US', regionCode: 'ca')))->toBe(['US-CA', 'US']);
});

it('matches postcode ranges and ignores zones whose pattern or region does not fit', function () {
    ($this->zone)('RU', [['country_code' => 'RU']]);
    ($this->zone)('RU-SPB', [['country_code' => 'RU', 'postcode_pattern' => '190000-199999']]);

    expect(($this->resolve)(new Address('RU', postcode: '191186')))->toBe(['RU-SPB', 'RU'])
        ->and(($this->resolve)(new Address('RU', postcode: '101000')))->toBe(['RU'])
        ->and(($this->resolve)(new Address('RU')))->toBe(['RU']);
});

it('breaks ties by priority (higher first) and skips inactive zones or other countries', function () {
    ($this->zone)('A', [['country_code' => 'DE']], priority: 1);
    ($this->zone)('B', [['country_code' => 'DE']], priority: 5);
    ($this->zone)('C', [['country_code' => 'DE']], priority: 9, active: false);
    ($this->zone)('D', [['country_code' => 'FR']], priority: 9);

    expect(($this->resolve)(new Address('DE')))->toBe(['B', 'A']);
});

it('scores a zone by its best member', function () {
    ($this->zone)('MIXED', [['country_code' => 'DE'], ['country_code' => 'DE', 'postcode_pattern' => '10*']]);
    ($this->zone)('PLAIN', [['country_code' => 'DE']]);

    expect(($this->resolve)(new Address('DE', postcode: '10115')))->toBe(['MIXED', 'PLAIN']);
});
