<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Contracts;

use DateTimeInterface;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;

interface ExchangeRateRepository
{
    /**
     * Latest rate valid at $at (default now): direct, inverse, or crossed through the base currency.
     *
     * @throws ExchangeRateNotFound
     */
    public function rateAt(string $from, string $to, ?DateTimeInterface $at = null): ExchangeRateSnapshot;
}
