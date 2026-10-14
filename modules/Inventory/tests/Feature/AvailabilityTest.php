<?php

use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Domain\Contracts\ConfigurationAvailability;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Tests\Support\OptionFixtures;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\StockAvailability;
use Modules\Inventory\Infrastructure\ChannelConfigurationAvailability;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->ctx = new CommerceContext(locale: 'en', currency: 'RUB');
    $this->wh1 = F::warehouse(['code' => 'W1', 'priority' => 1]);
    $this->wh2 = F::warehouse(['code' => 'W2', 'priority' => 2]);
});

it('binds the Catalog availability extension point to stock', function () {
    expect(app(ConfigurationAvailability::class))->toBeInstanceOf(ChannelConfigurationAvailability::class);
});

it('sums available (on hand minus reserved) over the channel warehouses', function () {
    $variant = F::variant('AV-1');
    F::receive($this->wh1, $variant, '10');
    F::receive($this->wh2, $variant, '4');
    app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $variant->id, '3')]));

    $data = app(StockAvailability::class)->forVariant($variant->id, $this->ctx);

    expect($data->available)->toBe('11.0000')->and($data->onHand)->toBe('14.0000')->and($data->reserved)->toBe('3.0000')
        ->and($data->backorderable)->toBeFalse()
        ->and(array_map(fn ($w) => [$w->warehouseCode, $w->available], $data->perWarehouse))->toBe([['W1', '7.0000'], ['W2', '4.0000']]);

    $ofChannel = app(StockAvailability::class)->forVariant($variant->id, $this->ctx->with(channelId: 5));
    DB::table('inv_channel_warehouses')->insert(['channel_id' => 5, 'warehouse_id' => $this->wh2->id, 'priority' => 1]);
    $mapped = app(StockAvailability::class)->forVariant($variant->id, $this->ctx->with(channelId: 5));

    expect($ofChannel->available)->toBe('11.0000')->and($mapped->available)->toBe('4.0000');
});

it('answers in-stock for the requested quantity, never negative, and flags backorders', function () {
    $variant = F::variant('AV-2');
    $item = F::receive($this->wh1, $variant, '3');
    $availability = app(ConfigurationAvailability::class);

    expect($availability->availability($variant->id, '3', $this->ctx))->toMatchObject(['availableQuantity' => '3', 'inStock' => true, 'backorderable' => false])
        ->and($availability->availability($variant->id, '4', $this->ctx)->inStock)->toBeFalse()
        ->and($availability->availability($variant->id, 'garbage', $this->ctx)->inStock)->toBeTrue()
        ->and($availability->availability(987654, '1', $this->ctx))->toMatchObject(['availableQuantity' => '0', 'inStock' => false]);

    $item->forceFill(['backorder_policy' => 'allow', 'reserved' => 8])->save();
    expect($availability->availability($variant->id, '5', $this->ctx))->toMatchObject(['availableQuantity' => '0', 'inStock' => true, 'backorderable' => true]);
});

it('checks fulfilment of several variants before an order is placed', function () {
    $a = F::variant('AV-3');
    $b = F::variant('AV-4');
    F::receive($this->wh1, $a, '5');
    F::receive($this->wh1, $b, '1');

    $ok = app(StockAvailability::class)->canFulfil([$a->id => '5', $b->id => '1'], $this->ctx);
    $short = app(StockAvailability::class)->canFulfil([$a->id => '6', $b->id => '1'], $this->ctx);

    expect($ok->ok)->toBeTrue()->and($short->ok)->toBeFalse()
        ->and($short->shortages)->toHaveCount(1)->and($short->shortages[0]->variantId)->toBe($a->id)->and($short->shortages[0]->available)->toBe('5.0000');
});

it('feeds the Catalog configurator end to end: a configurable product reports stock per chosen variant', function () {
    $product = OptionFixtures::product([
        'color' => ['type' => OptionType::Swatch, 'values' => ['red' => 'Red', 'blue' => 'Blue']],
        'size' => ['values' => ['m' => 'M', 'l' => 'L']],
    ], 'POLO');
    GenerateVariants::make()->handle($product);

    $redM = ProductVariant::query()->where('sku', 'POLO-RED-M')->firstOrFail();
    $blueL = ProductVariant::query()->where('sku', 'POLO-BLUE-L')->firstOrFail();
    F::receive($this->wh1, $redM, '4');

    $resolve = fn (array $selections, string $qty = '1') => app(ConfigurationResolver::class)
        ->resolve($product->id, new ConfigurationInput($selections, $qty), $this->ctx);

    $inStock = $resolve(['color' => 'red', 'size' => 'm'], '2');
    expect($inStock->isValid)->toBeTrue()->and($inStock->variantId)->toBe($redM->id)
        ->and($inStock->availability->jsonSerialize())->toBe(['available_quantity' => '4', 'in_stock' => true, 'backorderable' => false]);

    expect($resolve(['color' => 'red', 'size' => 'm'], '5')->availability->inStock)->toBeFalse()
        ->and($resolve(['color' => 'blue', 'size' => 'l'])->availability->jsonSerialize())->toBe(['available_quantity' => '0', 'in_stock' => false, 'backorderable' => false]);

    app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $redM->id, '3')]));
    expect($resolve(['color' => 'red', 'size' => 'm'], '2')->availability->availableQuantity)->toBe('1');

    F::receive($this->wh2, $blueL, '9');
    expect($resolve(['color' => 'blue', 'size' => 'l'], '9')->availability->inStock)->toBeTrue();
});
