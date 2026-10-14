<?php

declare(strict_types=1);

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Application\Actions\VerifyStockProjection;

final class VerifyStockCommand extends Command
{
    protected $signature = 'inventory:verify';

    protected $description = 'Check that on-hand equals the sum of movements and reserved equals the active reservations';

    public function handle(VerifyStockProjection $verify): int
    {
        $drift = $verify->handle();

        if ($drift === []) {
            $this->info('Stock projections match the ledger.');

            return self::SUCCESS;
        }

        $this->table(['stock item', 'field', 'expected', 'actual'], array_map(fn (array $row): array => array_values($row), $drift));

        return self::FAILURE;
    }
}
