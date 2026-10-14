<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Consumers (Marketing, B2B) must drop the customer from segments and memberships.
 */
final class CustomerAnonymized extends DomainEvent
{
    public function __construct(
        public readonly int $customerId,
        public readonly string $customerUlid,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'customer.customer.anonymized';
    }

    public static function webhookAlias(): string
    {
        return 'customer.anonymized';
    }

    public function aggregateType(): string
    {
        return 'customer.customer';
    }

    public function aggregateId(): int
    {
        return $this->customerId;
    }

    public function aggregateUlid(): string
    {
        return $this->customerUlid;
    }

    public function payload(): array
    {
        return [
            'customer_id' => $this->customerId,
            'customer_ulid' => $this->customerUlid,
        ];
    }
}
