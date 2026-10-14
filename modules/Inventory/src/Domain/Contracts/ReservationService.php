<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Contracts;

use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Application\Data\ReservationResult;

interface ReservationService
{
    /**
     * Idempotent per (source type, source line). All lines or nothing: a shortage returns a failed result and
     * leaves stock untouched (when backorders are denied).
     */
    public function reserve(ReservationRequest $request): ReservationResult;

    /**
     * Gives back everything still reserved for the document (cancellation); partly shipped lines keep what shipped.
     */
    public function release(string $sourceType, int $sourceId, ?string $reason = null): void;

    /**
     * Ships (part of) a reserved line: the reservation shrinks and an `issue` movement lowers on-hand.
     */
    public function consume(string $sourceType, int $sourceLineId, string $quantity, ?string $idempotencyKey = null): void;
}
