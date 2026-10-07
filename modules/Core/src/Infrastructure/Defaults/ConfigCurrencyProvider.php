<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Defaults;

use Brick\Money\Currency;
use Modules\Core\Domain\Contracts\CurrencyProvider;

final class ConfigCurrencyProvider implements CurrencyProvider
{
    public function base(): string
    {
        return (string) config('app.base_currency', 'RUB');
    }

    public function activeOptions(): array
    {
        return [$this->base() => $this->base()];
    }

    public function decimals(string $currency): int
    {
        try {
            return Currency::of($currency)->getDefaultFractionDigits();
        } catch (\Throwable) {
            return 2;
        }
    }
}
