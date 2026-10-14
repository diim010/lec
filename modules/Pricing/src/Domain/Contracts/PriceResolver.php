<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Contracts;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Application\Data\PriceResult;
use Modules\Pricing\Domain\Exceptions\PriceNotFound;

/**
 * Prices variants for a CommerceContext through the calculation pipeline (stages tagged
 * `pricing.calculation.stages`).
 */
interface PriceResolver
{
    /**
     * @throws PriceNotFound
     */
    public function price(PriceRequest $request, CommerceContext $context): PriceResult;

    /**
     * Batch pricing with a constant number of queries. Lines that cannot be priced (no explicit price and
     * nothing to convert from) are absent from the result.
     *
     * @param  list<PriceRequest>  $requests
     * @return array<string, PriceResult> keyed by PriceRequest::$key
     */
    public function priceMany(array $requests, CommerceContext $context): array;
}
