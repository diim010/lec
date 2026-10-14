<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Modules\Tax\Application\Data\TaxCustomerData;
use Modules\Tax\Domain\Models\TaxExemptionCertificate;

/**
 * Document-level facts tax rules are evaluated against.
 */
final readonly class RuleContext
{
    /**
     * @param  list<int>  $zoneIds  resolved zones for the destination
     * @param  list<TaxExemptionCertificate>  $certificates  approved, in-force certificates of the customer
     */
    public function __construct(
        public TaxCustomerData $customer,
        public ?string $sellerCountry,
        public string $buyerCountry,
        public array $zoneIds,
        public ?int $channelId,
        public ?int $customerGroupId,
        public array $certificates = [],
    ) {}
}
