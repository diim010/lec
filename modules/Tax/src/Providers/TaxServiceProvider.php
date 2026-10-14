<?php

declare(strict_types=1);

namespace Modules\Tax\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Tax\Application\Calculation\BuiltInTaxCalculator;
use Modules\Tax\Domain\Contracts\TaxCalculator;
use Modules\Tax\Domain\Contracts\TaxClassDirectory;
use Modules\Tax\Domain\Contracts\TaxIdValidator;
use Modules\Tax\Domain\Contracts\TaxZoneResolver;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Domain\Policies;
use Modules\Tax\Infrastructure\EloquentTaxClassDirectory;
use Modules\Tax\Infrastructure\EloquentTaxZoneResolver;
use Modules\Tax\Infrastructure\NullTaxIdValidator;
use Modules\Tax\Infrastructure\ViesTaxIdValidator;

final class TaxServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Tax';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('tax.zones'),
            ...Permissions::crud('tax.classes'),
            ...Permissions::crud('tax.rates'),
            ...Permissions::crud('tax.rules'),
        ];
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->manifest()->path('config/tax.php'), 'tax');

        $this->app->singleton(TaxZoneResolver::class, EloquentTaxZoneResolver::class);
        $this->app->singleton(TaxClassDirectory::class, EloquentTaxClassDirectory::class);
        $this->app->bind(TaxCalculator::class, BuiltInTaxCalculator::class);
        $this->app->bind(
            TaxIdValidator::class,
            fn (): TaxIdValidator => config('tax.vies.enabled') ? new ViesTaxIdValidator : new NullTaxIdValidator,
        );
    }

    protected function bootModule(): void
    {
        foreach ([
            TaxZone::class => Policies\TaxZonePolicy::class,
            TaxClass::class => Policies\TaxClassPolicy::class,
            TaxRate::class => Policies\TaxRatePolicy::class,
            TaxRule::class => Policies\TaxRulePolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }

        $this->loadViewsFrom($this->manifest()->path('resources/views'), 'tax');
    }
}
