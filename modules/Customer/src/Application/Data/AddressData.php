<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Data;

use Modules\Core\Domain\Address\Address;

final readonly class AddressData
{
    public function __construct(
        public int $id,
        public string $publicId,
        public ?string $label,
        public Address $address,
        public ?string $taxId,
        public bool $isDefaultBilling,
        public bool $isDefaultShipping,
    ) {}
}
