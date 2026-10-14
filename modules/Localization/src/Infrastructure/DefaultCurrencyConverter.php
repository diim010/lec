<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure;

use Brick\Math\BigDecimal;
use DateTimeInterface;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Application\Data\ConversionResult;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Localization\Domain\Enums\RoundingMode;
use Modules\Localization\Domain\Models\Currency;

final class DefaultCurrencyConverter implements CurrencyConverter
{
    public function __construct(
        private readonly ExchangeRateRepository $rates,
        private readonly CurrencyProvider $currencies,
    ) {}

    public function convert(Money $money, string $to, ?DateTimeInterface $at = null): ConversionResult
    {
        $snapshot = $this->rates->rateAt($money->currency, $to, $at);

        return new ConversionResult($this->convertWith($money, $snapshot), $snapshot);
    }

    public function convertWith(Money $money, ExchangeRateSnapshot $rate): Money
    {
        if ($rate->base !== $money->currency) {
            throw new \InvalidArgumentException("Rate {$rate->base}→{$rate->quote} cannot convert {$money->currency}.");
        }

        if ($rate->base === $rate->quote) {
            return $money;
        }

        $target = strtoupper($rate->quote);
        $decimals = $this->currencies->decimals($target);
        $amount = BigDecimal::of($money->decimal())->multipliedBy($rate->rate)
            ->toScale($decimals, $this->roundingMode($target)->toBrick());

        return Money::of((string) $amount, $target, $decimals);
    }

    public function round(Money $money, bool $cash = false): Money
    {
        $currency = Currency::query()->where('code', $money->currency)->first();
        $step = $cash ? $currency?->cash_rounding_step : null;

        if ($step === null || $step <= 1) {
            return $money;
        }

        $rounded = BigDecimal::of($money->minor)->dividedBy($step, 0, $this->roundingMode($money->currency)->toBrick())->multipliedBy($step);

        return Money::ofMinor($rounded->toInt(), $money->currency, $money->scale);
    }

    private function roundingMode(string $currency): RoundingMode
    {
        return once(fn (): array => Currency::query()->pluck('rounding_mode', 'code')->all())[$currency] ?? RoundingMode::HalfUp;
    }
}
