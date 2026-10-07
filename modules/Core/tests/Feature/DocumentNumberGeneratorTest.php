<?php

use Modules\Core\Infrastructure\Sequences\DocumentNumberGenerator;

it('refuses to issue numbers outside a transaction', function () {
    // RefreshDatabase keeps one open transaction; simulate "outside" by committing it away.
    DB::commit();
    try {
        app(DocumentNumberGenerator::class)->next('x');
    } finally {
        DB::beginTransaction();
    }
})->throws(LogicException::class);

it('issues sequential, formatted document numbers per sequence', function () {
    $gen = app(DocumentNumberGenerator::class);
    $year = now()->format('Y');

    expect($gen->next('sales.order', 'SO'))->toBe("SO-{$year}-000001")
        ->and($gen->next('sales.order', 'SO'))->toBe("SO-{$year}-000002")
        ->and($gen->next('finance.invoice', 'INV', '{prefix}{Y}{seq:5}'))->toBe("INV{$year}00001");
});

it('restarts numbering when the yearly period changes', function () {
    $gen = app(DocumentNumberGenerator::class);
    $this->travelTo(now()->setDate(2030, 12, 31));
    $gen->next('sales.order', 'SO');
    $gen->next('sales.order', 'SO');

    $this->travelTo(now()->setDate(2031, 1, 1));
    expect($gen->next('sales.order', 'SO'))->toBe('SO-2031-000001');
});
