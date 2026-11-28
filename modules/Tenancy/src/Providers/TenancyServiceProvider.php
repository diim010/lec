<?php

declare(strict_types=1);

namespace Modules\Tenancy\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Domain\Policies\DistributorPolicy;
use Modules\Tenancy\Domain\Policies\TenantPolicy;

final class TenancyServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Tenancy';
    }

    /**
     * Tenancy administration requires the main administrator (super-admin); no separate permissions.
     */
    public function permissions(): array
    {
        return [];
    }

    protected function bootModule(): void
    {
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Distributor::class, DistributorPolicy::class);
    }
}
