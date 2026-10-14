<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Carries the names of changed attributes only, never their values (no PII in the outbox).
 */
final class CustomerUpdated extends DomainEvent
{
    /**
     * @param  list<string>  $changed
     */
    public function __construct(
        public readonly int $customerId,
        public readonly string $customerUlid,
        public readonly array $changed,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'customer.customer.updated';
    }

    public static function webhookAlias(): string
    {
        return 'customer.updated';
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
            'changed' => $this->changed,
        ];
    }
}
