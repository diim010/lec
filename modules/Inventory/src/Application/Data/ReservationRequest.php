<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

use DateTimeInterface;

/**
 * All-or-nothing reservation of a document's lines. `channelId` limits the warehouses that may serve it
 * (null or an unmapped channel: every active warehouse).
 */
final readonly class ReservationRequest
{
    /**
     * @param  list<ReservationLine>  $lines
     */
    public function __construct(
        public string $sourceType,
        public int $sourceId,
        public array $lines,
        public ?int $channelId = null,
        public ?DateTimeInterface $expiresAt = null,
    ) {}
}
