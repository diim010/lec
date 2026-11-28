<?php

declare(strict_types=1);

namespace Modules\Catalog\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionRule;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\Policies;
use Modules\Catalog\Filament\Dashboard\DraftProductsAttentionSource;
use Modules\Catalog\Infrastructure\DefaultConfigurationResolver;
use Modules\Catalog\Infrastructure\EloquentProductCatalog;
use Modules\Catalog\Infrastructure\PublicAttributeCodes;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Catalog';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('catalog.products', ['publish']),
            ...Permissions::crud('catalog.variants', ['generate']),
            ...Permissions::crud('catalog.categories'),
            ...Permissions::crud('catalog.brands'),
            ...Permissions::crud('catalog.options'),
            ...Permissions::crud('catalog.attributes'),
        ];
    }

    public function attentionSources(): array
    {
        return [DraftProductsAttentionSource::class];
    }

    public function register(): void
    {
        $this->app->singleton(ProductCatalog::class, EloquentProductCatalog::class);
        $this->app->singleton(ConfigurationResolver::class, DefaultConfigurationResolver::class);
        $this->app->scoped(PublicAttributeCodes::class);
    }

    protected function bootModule(): void
    {
        foreach ([
            Product::class => Policies\ProductPolicy::class,
            ProductVariant::class => Policies\ProductVariantPolicy::class,
            Category::class => Policies\CategoryPolicy::class,
            Brand::class => Policies\BrandPolicy::class,
            Option::class => Policies\OptionPolicy::class,
            OptionRule::class => Policies\OptionRulePolicy::class,
            Attribute::class => Policies\AttributePolicy::class,
            AttributeSet::class => Policies\AttributeSetPolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }
}
