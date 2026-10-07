<?php

declare(strict_types=1);

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Infrastructure\Outbox\RelayOutbox;

final class RelayOutboxCommand extends Command
{
    protected $signature = 'outbox:relay';

    protected $description = 'Publish pending outbox messages to webhook endpoints';

    public function handle(): int
    {
        $this->info('Published: '.(new RelayOutbox)->handle());

        return self::SUCCESS;
    }
}
