<?php

use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Core\Domain\Money\Money;
use Modules\Marketing\Application\Actions\EvaluatePromotions;
use Modules\Marketing\Application\Data\CartSnapshotData;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Filament\Resources\Promotions\Pages\ManagePromotions;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->superAdmin());
});

it('is not vulnerable to SQL injection in table search', function (string $payload) {
    Promotion::factory()->create(['code' => 'safe-code']);

    $component = Livewire::test(ManagePromotions::class)->searchTable($payload);

    expect($component->html())->not->toContain('<script>alert')
        ->and(Promotion::query()->count())->toBe(1);
})->with([
    "' OR '1'='1",
    "safe' OR 1=1--",
    "' UNION SELECT NULL,NULL,NULL--",
    "'; DROP TABLE mkt_promotions;--",
]);

it('escapes dangerous content in promotion codes and names', function () {
    Promotion::factory()->create([
        'code' => 'safe',
        'name' => ['en' => '<script>alert("xss")</script>', 'ru' => 'Безопасно'],
    ]);

    $html = Livewire::test(ManagePromotions::class)->html();

    expect($html)->not->toContain('<script>alert("xss")</script>')
        ->and($html)->toContain('&lt;');
});

it('cannot mass assign protected attributes through the form', function () {
    Livewire::test(ManagePromotions::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'safe',
            'name.en' => 'Safe',
            'name.ru' => 'Безопасно',
            'id' => 999,
            'public_id' => '01HACKEDHACKEDHACKEDHACKED0',
        ])
        ->assertHasNoFormErrors();

    $promotion = Promotion::query()->where('code', 'safe')->firstOrFail();

    expect($promotion->id)->not->toBe(999)
        ->and($promotion->public_id)->not->toBe('01HACKEDHACKEDHACKEDHACKED0');
});

it('rejects malformed promotion rules instead of granting a discount', function (array $data) {
    Livewire::test(ManagePromotions::class)
        ->callAction(TestAction::make(CreateAction::class), $data)
        ->assertHasFormErrors();

    expect(Promotion::query()->count())->toBe(0);
})->with([
    'array code' => [['code' => ['x'], 'name.en' => 'X', 'name.ru' => 'X']],
    'null code' => [['code' => null, 'name.en' => 'X', 'name.ru' => 'X']],
    'array name' => [['code' => 'x', 'name.en' => 'X', 'name.ru' => ['x']]],
    'huge code' => [['code' => str_repeat('a', 5000), 'name.en' => 'X', 'name.ru' => 'X']],
    'null byte in code' => [['code' => "ab\0c", 'name.en' => 'X', 'name.ru' => 'X']],
]);

it('keeps an unknown condition type inert', function () {
    Promotion::factory()->create([
        'code' => 'unknown-condition',
        'actions' => [['type' => 'percent_off', 'value' => '90']],
        'conditions' => [['type' => 'unknown', 'value' => 'x']],
    ]);

    $result = EvaluatePromotions::make()->handle(
        new CartSnapshotData(
            key: 'cart:security',
            subtotal: Money::ofMinor(100000, 'RUB'),
        ),
    );

    expect($result->adjustments)->toBeEmpty()
        ->and($result->discountTotal->minor)->toBe(0);
});
