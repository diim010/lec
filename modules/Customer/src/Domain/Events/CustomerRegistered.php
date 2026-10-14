<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Ids only: the outbox and webhook deliveries must never hold personal data (no email, no names).
 */
final class CustomerRegistered extends DomainEvent
{
    public function __construct(
        public readonly int $customerId,
        public readonly string $customerUlid,
        public readonly ?int $userId,
        public readonly int $groupId,
        public readonly string $type,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'customer.customer.registered';
    }

    public static function webhookAlias(): string
    {
        return 'customer.created';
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
            'user_id' => $this->userId,
            'group_id' => $this->groupId,
            'type' => $this->type,
        ];
    }
}
