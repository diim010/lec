<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Authorization\Roles;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Domain\Models\User;

class DatabaseSeeder extends Seeder
{
    /**
     * Local/demo seed. Credentials for the demo admin come from SEED_ADMIN_EMAIL /
     * SEED_ADMIN_PASSWORD (defaults are for local development only).
     */
    public function run(): void
    {
        SyncPermissions::make()->handle();

        if (app()->isProduction() && blank(env('SEED_ADMIN_PASSWORD'))) {
            throw new \RuntimeException('Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD to seed a production installation.');
        }

        $admin = User::query()->updateOrCreate(
            ['email' => env('SEED_ADMIN_EMAIL', 'admin@lec.test')],
            ['name' => 'Administrator', 'password' => env('SEED_ADMIN_PASSWORD', 'admin-password-local'), 'is_active' => true],
        );
        $admin->assignRole(Roles::SUPER_ADMIN);

        $this->call(app(ModuleRegistry::class)->seeders());
    }
}
