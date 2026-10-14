<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

final class CustomerGroupChanged extends DomainEvent
{
    public function __construct(
        public readonly int $customerId,
        public readonly string $customerUlid,
        public readonly int $fromGroupId,
        public readonly int $toGroupId,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'customer.customer.group_changed';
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
            'from_group_id' => $this->fromGroupId,
            'to_group_id' => $this->toGroupId,
        ];
    }
}
