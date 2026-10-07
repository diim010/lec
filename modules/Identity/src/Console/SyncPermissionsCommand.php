<?php

declare(strict_types=1);

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Modules\Identity\Application\Actions\SyncPermissions;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Create permissions declared by enabled modules and the super-admin role';

    public function handle(): int
    {
        $result = SyncPermissions::make()->handle();

        $this->info("Permissions synced: {$result['created']} created, {$result['total']} total.");

        return self::SUCCESS;
    }
}
