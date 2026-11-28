<?php

use Modules\Identity\Application\PartnerPanels;

test('normalizes panel identifiers without trusting their case or alias', function (?string $input, ?string $expected) {
    expect(PartnerPanels::normalizePanel($input))->toBe($expected);
})->with([
    'dealer' => ['dealer', 'dealer'],
    'uppercase distributor' => ['DISTRIBUTOR', 'distributor'],
    'padded seller' => ['  seller  ', 'seller'],
    'sales representative alias' => ['sales-rep', 'seller'],
    'uppercase configured role' => ['SALES-REP', 'seller'],
    'unknown panel' => ['admin', null],
    'path traversal' => ['../dealer', null],
    'null' => [null, null],
]);

test('resolves canonical paths and roles for every panel', function (string $panelId, string $path, string $role) {
    expect(PartnerPanels::path($panelId))->toBe($path)
        ->and(PartnerPanels::role($panelId))->toBe($role)
        ->and(PartnerPanels::url($panelId))->toBe(url($path));
})->with([
    'dealer' => ['dealer', 'dealer', 'dealer'],
    'distributor' => ['distributor', 'distributor', 'distributor'],
    'seller' => ['seller', 'seller', 'sales-rep'],
]);

test('tryRole does not throw when a configured panel disappears', function () {
    expect(PartnerPanels::tryRole('dealer'))->toBe('dealer')
        ->and(PartnerPanels::tryRole('removed-panel'))->toBeNull();
});
