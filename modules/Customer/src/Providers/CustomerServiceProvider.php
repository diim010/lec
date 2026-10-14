<?php

declare(strict_types=1);

namespace Modules\Customer\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Customer\Domain\Contracts\CustomerDirectory;
use Modules\Customer\Domain\Contracts\CustomerGroupDirectory;
use Modules\Customer\Domain\Events\CustomerAnonymized;
use Modules\Customer\Domain\Events\CustomerGroupChanged;
use Modules\Customer\Domain\Events\CustomerRegistered;
use Modules\Customer\Domain\Events\CustomerUpdated;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Domain\Policies\AddressPolicy;
use Modules\Customer\Domain\Policies\CustomerGroupPolicy;
use Modules\Customer\Domain\Policies\CustomerPolicy;
use Modules\Customer\Infrastructure\EloquentCustomerDirectory;
use Modules\Customer\Infrastructure\EloquentCustomerGroupDirectory;

final class CustomerServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Customer';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('customer.customers', ['anonymize', 'export']),
            ...Permissions::crud('customer.groups'),
            ...Permissions::crud('customer.addresses'),
        ];
    }

    public function register(): void
    {
        $this->app->singleton(CustomerDirectory::class, EloquentCustomerDirectory::class);
        $this->app->singleton(CustomerGroupDirectory::class, EloquentCustomerGroupDirectory::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(CustomerGroup::class, CustomerGroupPolicy::class);
        Gate::policy(Address::class, AddressPolicy::class);

        $this->app->make(EventCatalog::class)->register(
            CustomerRegistered::class,
            CustomerUpdated::class,
            CustomerGroupChanged::class,
            CustomerAnonymized::class,
        );
    }
}
