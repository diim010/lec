<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Pricing\Domain\Enums\PriceListType;
use Modules\Pricing\Domain\Models\PriceList;

/** @extends Factory<PriceList> */
final class PriceListFactory extends Factory
{
    protected $model = PriceList::class;

    public function definition(): array
    {
        $code = strtolower(fake()->unique()->bothify('list-####'));

        return [
            'code' => $code,
            'name' => ['ru' => "Прайс-лист {$code}", 'en' => "Price list {$code}"],
            'type' => PriceListType::Retail,
            'currency' => 'RUB',
            'tax_mode' => TaxMode::Inclusive,
            'auto_convert' => false,
            'priority' => 0,
            'is_active' => true,
        ];
    }

    public function currency(string $currency): self
    {
        return $this->state(['currency' => $currency]);
    }

    public function wholesale(): self
    {
        return $this->state(['type' => PriceListType::Wholesale, 'tax_mode' => TaxMode::Exclusive]);
    }

    /**
     * @param  array<string, mixed>  $conversion
     */
    public function convertingFrom(PriceList $source, array $conversion = []): self
    {
        return $this->state(['auto_convert' => true, 'conversion' => ['source_price_list_id' => $source->id, ...$conversion]]);
    }
}
