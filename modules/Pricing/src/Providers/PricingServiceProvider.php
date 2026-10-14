<?php

declare(strict_types=1);

namespace Modules\Pricing\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Catalog\Domain\Contracts\ConfigurationPricer;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Pricing\Application\Calculation\PriceCalculationPipeline;
use Modules\Pricing\Application\Calculation\PriceListSelector;
use Modules\Pricing\Application\Calculation\Stages\BasePriceStage;
use Modules\Pricing\Application\Calculation\Stages\CurrencyFallbackStage;
use Modules\Pricing\Application\Calculation\Stages\OptionModifiersStage;
use Modules\Pricing\Application\Calculation\Stages\PriceRulesStage;
use Modules\Pricing\Application\Calculation\Stages\RoundingStage;
use Modules\Pricing\Application\Calculation\Stages\TierPriceStage;
use Modules\Pricing\Domain\Contracts\PriceListAdmin;
use Modules\Pricing\Domain\Contracts\PriceListResolver;
use Modules\Pricing\Domain\Contracts\PriceResolver;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Domain\Policies;
use Modules\Pricing\Filament\Livewire\ProductPricesPanel;
use Modules\Pricing\Infrastructure\DefaultPriceResolver;
use Modules\Pricing\Infrastructure\EloquentPriceListAdmin;
use Modules\Pricing\Infrastructure\PriceListIndex;
use Modules\Pricing\Infrastructure\PricingConfigurationPricer;
use Modules\Pricing\Infrastructure\VariantLookup;

final class PricingServiceProvider extends ModuleServiceProvider
{
    /** Container tag of the pipeline stages (ADR-0010): client modules tag their own PriceCalculationStage here. */
    public const STAGES_TAG = 'pricing.calculation.stages';

    public function moduleName(): string
    {
        return 'Pricing';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('pricing.price_lists'),
            ...Permissions::crud('pricing.prices'),
            ...Permissions::crud('pricing.rules'),
        ];
    }

    public function register(): void
    {
        $this->app->singleton(PriceListSelector::class);
        $this->app->bind(PriceListResolver::class, PriceListSelector::class);
        $this->app->bind(PriceResolver::class, DefaultPriceResolver::class);
        $this->app->bind(PriceListAdmin::class, EloquentPriceListAdmin::class);
        $this->app->bind(ConfigurationPricer::class, PricingConfigurationPricer::class);
        $this->app->scoped(PriceListIndex::class);
        $this->app->scoped(VariantLookup::class);

        $this->app->tag([
            BasePriceStage::class,
            TierPriceStage::class,
            OptionModifiersStage::class,
            PriceRulesStage::class,
            CurrencyFallbackStage::class,
            RoundingStage::class,
        ], self::STAGES_TAG);

        $this->app->bind(
            PriceCalculationPipeline::class,
            fn (Application $app): PriceCalculationPipeline => new PriceCalculationPipeline($app->tagged(self::STAGES_TAG)),
        );
    }

    protected function bootModule(): void
    {
        foreach ([
            PriceList::class => Policies\PriceListPolicy::class,
            Price::class => Policies\PricePolicy::class,
            PriceRule::class => Policies\PriceRulePolicy::class,
            PriceListAssignment::class => Policies\PriceListAssignmentPolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }

        $this->loadViewsFrom($this->manifest()->path('resources/views'), 'pricing');

        Livewire::component('pricing.product-prices', ProductPricesPanel::class);
    }
}
