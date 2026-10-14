<?php

declare(strict_types=1);

namespace Modules\Localization\Application\Data;

use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;

final readonly class ConversionResult
{
    public function __construct(
        public Money $money,
        public ExchangeRateSnapshot $rate,
    ) {}
}
