<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class FulfilmentCheck
{
    /**
     * @param  list<StockShortage>  $shortages
     */
    public function __construct(
        public bool $ok,
        public array $shortages = [],
    ) {}
}
