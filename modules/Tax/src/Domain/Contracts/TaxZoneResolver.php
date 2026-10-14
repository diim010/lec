<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Contracts;

use Modules\Core\Domain\Address\Address;
use Modules\Tax\Application\Data\TaxZoneData;

interface TaxZoneResolver
{
    /**
     * Active zones matching the address, most specific first (postcode > region > country), then priority.
     *
     * @return list<TaxZoneData>
     */
    public function resolve(Address $address): array;
}
