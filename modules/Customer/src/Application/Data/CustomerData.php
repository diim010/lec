<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Data;

use Modules\Core\Domain\Address\Address;
use Modules\Customer\Domain\Enums\CustomerType;

/**
 * Read model other modules (Sales, B2B, Tax) receive instead of the Customer entity.
 */
final readonly class CustomerData
{
    public function __construct(
        public int $id,
        public string $publicId,
        public ?int $userId,
        public int $groupId,
        public CustomerType $type,
        public string $email,
        public string $firstName,
        public string $lastName,
        public ?string $phone,
        public ?string $locale,
        public ?string $currency,
        public ?string $taxId,
        public bool $acceptsMarketing,
        public bool $isActive,
        public bool $isAnonymized,
        public ?Address $defaultBillingAddress,
        public ?Address $defaultShippingAddress,
    ) {}

    public function fullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function isBusiness(): bool
    {
        return $this->type === CustomerType::Business;
    }
}
