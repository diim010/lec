<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Context;

/**
 * Commerce context passed to every resolver (pricing, tax, inventory, promotions).
 * Built by the Localization module's middleware for API requests and by the
 * admin panel for back-office operations. Holds ids only to keep modules decoupled.
 */
final readonly class CommerceContext
{
    public function __construct(
        public string $locale,
        public string $currency,
        public ?int $channelId = null,
        public ?int $customerId = null,
        public ?int $customerGroupId = null,
        public ?int $companyId = null,
        public ?string $countryCode = null,
        public ?string $region = null,
        public ?string $postcode = null,
        public bool $pricesIncludeTax = true,
    ) {}

    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
