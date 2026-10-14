<?php

declare(strict_types=1);

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Application\Actions\SweepExpiredReservations;

final class ExpireReservationsCommand extends Command
{
    protected $signature = 'inventory:expire-reservations';

    protected $description = 'Release stock reservations whose expiry has passed';

    public function handle(SweepExpiredReservations $sweep): int
    {
        $this->info("Released reservations of {$sweep->handle()} document(s).");

        return self::SUCCESS;
    }
}
