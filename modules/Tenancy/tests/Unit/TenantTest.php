<?php

use Modules\Tenancy\Domain\Models\Tenant;

it('normalizes subdomains to lowercase trimmed labels', function (string $input, string $expected) {
    expect(Tenant::normalizeSubdomain($input))->toBe($expected);
})->with([
    'lowercases' => ['ACME', 'acme'],
    'trims' => ['  acme  ', 'acme'],
    'trims and lowercases' => ['  ACME.Example ', 'acme.example'],
    'already clean' => ['acme', 'acme'],
]);

it('normalizes custom domains', function (string $input, string $expected) {
    expect(Tenant::normalizeDomain($input))->toBe($expected);
})->with([
    'lowercases' => ['ACME.COM', 'acme.com'],
    'trims' => ['  acme.com  ', 'acme.com'],
    'strips https scheme' => ['https://acme.com', 'acme.com'],
    'strips http scheme' => ['http://acme.com', 'acme.com'],
    'strips path' => ['https://acme.com/path/page', 'acme.com'],
    'strips trailing dot' => ['acme.com.', 'acme.com'],
    'strips scheme and path' => ['https://ACME.com/shop', 'acme.com'],
]);

it('matches valid DNS labels and rejects invalid subdomains', function (string $subdomain, bool $valid) {
    expect(preg_match(Tenant::SUBDOMAIN_PATTERN, $subdomain) === 1)->toBe($valid);
})->with([
    'simple' => ['acme', true],
    'with digits' => ['acme123', true],
    'with hyphen' => ['acme-corp', true],
    'single char' => ['a', true],
    'max 63' => [str_repeat('a', 63), true],
    'empty' => ['', false],
    'leading hyphen' => ['-acme', false],
    'trailing hyphen' => ['acme-', false],
    'only hyphens' => ['--', false],
    'uppercase rejected by pattern' => ['ACME', false],
    'underscore' => ['acme_corp', false],
    'space' => ['acme corp', false],
    'dot' => ['acme.corp', false],
    'slash' => ['acme/corp', false],
    'too long 64' => [str_repeat('a', 64), false],
    'wildcard' => ['*.acme', false],
]);

it('blocks reserved platform subdomains', function () {
    $tenant = new Tenant(['subdomain' => 'acme']);

    expect($tenant->isSubdomainReserved('admin'))->toBeTrue()
        ->and($tenant->isSubdomainReserved('ADMIN'))->toBeTrue()
        ->and($tenant->isSubdomainReserved('  admin '))->toBeTrue()
        ->and($tenant->isSubdomainReserved('acme'))->toBeFalse()
        ->and(in_array('www', Tenant::RESERVED_SUBDOMAINS, true))->toBeTrue();
});
