<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

final class ReservationReleased extends DomainEvent
{
    public function __construct(
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly ?string $reason,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'inventory.reservation.released';
    }

    public function aggregateType(): string
    {
        return 'inventory.reservation';
    }

    public function aggregateId(): int
    {
        return $this->sourceId;
    }

    public function payload(): array
    {
        return ['source_type' => $this->sourceType, 'source_id' => $this->sourceId, 'reason' => $this->reason];
    }
}
