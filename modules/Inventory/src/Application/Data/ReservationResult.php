<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

/**
 * Typed outcome of ReservationService::reserve(): a shortage is a result, not an exception.
 */
final readonly class ReservationResult
{
    /**
     * @param  list<ReservationData>  $reservations
     * @param  list<StockShortage>  $shortages
     */
    public function __construct(
        public bool $ok,
        public array $reservations = [],
        public array $shortages = [],
        public bool $alreadyReserved = false,
    ) {}
}
