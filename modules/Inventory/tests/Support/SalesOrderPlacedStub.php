<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

if (! class_exists(FakeOrderPlaced::class)) {
    /**
     * Stands in for the Sales event in Inventory tests: same public name, same payload shape, no Sales import.
     */
    final class FakeOrderPlaced extends DomainEvent
    {
        /**
         * @param  array<string, mixed>  $data
         */
        public function __construct(public readonly array $data)
        {
            parent::__construct();
        }

        public static function eventName(): string
        {
            return 'sales.order.placed';
        }

        public function aggregateType(): string
        {
            return 'sales.order';
        }

        public function aggregateId(): int
        {
            return (int) $this->data['order_id'];
        }

        public function payload(): array
        {
            return $this->data;
        }
    }
}
