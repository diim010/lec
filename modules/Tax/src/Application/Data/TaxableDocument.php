<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use Carbon\CarbonImmutable;
use Modules\Core\Domain\Address\Address;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Enums\TaxMode;

final readonly class TaxableDocument
{
    /**
     * @param  list<TaxableLine>  $lines
     * @param  ?Money  $documentDiscount  not yet distributed discount on goods; the calculator allocates it
     *                                    across `lines` proportionally to their amounts (shipping excluded)
     */
    public function __construct(
        public TaxMode $priceMode,
        public string $currency,
        public array $lines,
        public TaxCustomerData $customer,
        public Address $destination,
        public CarbonImmutable $date,
        public ?TaxableLine $shipping = null,
        public ?Address $origin = null,
        public ?Money $documentDiscount = null,
    ) {}
}
