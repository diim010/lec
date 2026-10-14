<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Contracts;

use DateTimeInterface;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Application\Data\ConversionResult;

interface CurrencyConverter
{
    /** Convert with the rate valid at $at; the snapshot must be stored on documents. */
    public function convert(Money $money, string $to, ?DateTimeInterface $at = null): ConversionResult;

    /** Convert with a fixed snapshot (re-computing a document reproduces the same numbers). */
    public function convertWith(Money $money, ExchangeRateSnapshot $rate): Money;

    /** Apply the currency's rounding mode and, for cash payments, its cash rounding step. */
    public function round(Money $money, bool $cash = false): Money;
}
