<?php

declare(strict_types=1);

namespace Modules\Tenancy\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Tenancy ships no default records; the main administrator creates tenants and distributors.
 * Kept as a hook so `php artisan db:seed` and module seeder wiring stay uniform.
 */
final class TenancySeeder extends Seeder
{
    public function run(): void
    {
        // No-op: no demo tenants/distributors are seeded.
    }
}
