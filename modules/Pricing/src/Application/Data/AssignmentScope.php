<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use InvalidArgumentException;

/**
 * Who a price list is assigned to. At least one id is required; several narrow the scope (AND).
 */
final readonly class AssignmentScope
{
    public function __construct(
        public ?int $channelId = null,
        public ?int $customerGroupId = null,
        public ?int $customerId = null,
        public ?int $companyId = null,
    ) {
        if ($channelId === null && $customerGroupId === null && $customerId === null && $companyId === null) {
            throw new InvalidArgumentException('An assignment scope needs a channel, customer group, customer or company.');
        }
    }

    public static function company(int $companyId): self
    {
        return new self(companyId: $companyId);
    }

    public static function customerGroup(int $groupId): self
    {
        return new self(customerGroupId: $groupId);
    }

    public static function channel(int $channelId): self
    {
        return new self(channelId: $channelId);
    }

    public static function customer(int $customerId): self
    {
        return new self(customerId: $customerId);
    }
}
