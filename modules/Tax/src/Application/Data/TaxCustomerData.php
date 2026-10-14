<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use Modules\Tax\Domain\Enums\TaxCustomerType;
use Modules\Tax\Domain\Enums\TaxIdStatus;

final readonly class TaxCustomerData
{
    /**
     * @param  ?TaxIdStatus  $taxIdStatus  null = not checked yet
     */
    public function __construct(
        public TaxCustomerType $type = TaxCustomerType::Person,
        public ?string $taxId = null,
        public ?TaxIdStatus $taxIdStatus = null,
        public ?int $customerGroupId = null,
        public ?int $companyId = null,
        public ?int $customerId = null,
    ) {}
}
