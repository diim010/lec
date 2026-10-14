<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Core\Domain\Money\Money;

final readonly class ConfigurationPrice
{
    public function __construct(
        public Money $unit,
        public ?Money $compareAt = null,
    ) {}
}
