<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Inventory\Domain\Enums\ReservationStatus;
use Modules\Inventory\Domain\Models\Reservation;
use Modules\Inventory\Infrastructure\EloquentReservationService;
use Throwable;

/**
 * Gives expired reservations back to free stock. Each document is processed in its own transaction so one
 * failing document never blocks the others; safe to run concurrently and repeatedly.
 */
final class SweepExpiredReservations extends Action
{
    public function __construct(private readonly EloquentReservationService $reservations) {}

    /**
     * @return int number of documents whose reservations were released
     */
    public function handle(int $limit = 500): int
    {
        $sources = Reservation::query()
            ->where('status', ReservationStatus::Active)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->select('source_type', 'source_id')
            ->distinct()
            ->orderBy('source_type')->orderBy('source_id')
            ->limit($limit)
            ->get();

        $released = 0;

        foreach ($sources as $source) {
            try {
                $this->reservations->expire($source->source_type, $source->source_id);
                $released++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $released;
    }
}
