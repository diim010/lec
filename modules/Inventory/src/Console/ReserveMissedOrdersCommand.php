<?php

declare(strict_types=1);

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Application\Actions\ReserveMissedOrders;

final class ReserveMissedOrdersCommand extends Command
{
    protected $signature = 'inventory:reserve-missed-orders';

    protected $description = 'Reserve stock for placed orders whose event was not consumed (lost in-process delivery)';

    public function handle(ReserveMissedOrders $missed): int
    {
        $this->info("Reserved {$missed->handle()} missed order(s).");

        return self::SUCCESS;
    }
}
