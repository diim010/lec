<?php

declare(strict_types=1);

namespace Modules\Localization\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Localization\Application\Actions\FetchExchangeRates;
use Modules\Localization\Console\FetchExchangeRatesCommand;
use Modules\Localization\Domain\Contracts\ChannelDirectory;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Domain\Models\Locale;
use Modules\Localization\Domain\Models\Region;
use Modules\Localization\Domain\Models\UnitOfMeasure;
use Modules\Localization\Domain\Policies;
use Modules\Localization\Http\Middleware\ResolveCommerceContext;
use Modules\Localization\Infrastructure\DatabaseCurrencyProvider;
use Modules\Localization\Infrastructure\DatabaseLocaleProvider;
use Modules\Localization\Infrastructure\DefaultCurrencyConverter;
use Modules\Localization\Infrastructure\EloquentChannelDirectory;
use Modules\Localization\Infrastructure\EloquentExchangeRateRepository;
use Modules\Localization\Infrastructure\Rates\CbrRateProvider;
use Modules\Localization\Infrastructure\Rates\EcbRateProvider;

final class LocalizationServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Localization';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('localization.locales'),
            ...Permissions::crud('localization.currencies'),
            ...Permissions::crud('localization.rates'),
            ...Permissions::crud('localization.countries'),
            ...Permissions::crud('localization.channels'),
            ...Permissions::crud('localization.units'),
        ];
    }

    public function register(): void
    {
        // Replace Core's config-based defaults with database-backed providers.
        $this->app->singleton(CurrencyProvider::class, DatabaseCurrencyProvider::class);
        $this->app->singleton(LocaleProvider::class, DatabaseLocaleProvider::class);

        $this->app->singleton(ExchangeRateRepository::class, EloquentExchangeRateRepository::class);
        $this->app->singleton(CurrencyConverter::class, DefaultCurrencyConverter::class);
        $this->app->singleton(ChannelDirectory::class, EloquentChannelDirectory::class);

        $this->app->tag([CbrRateProvider::class, EcbRateProvider::class], 'localization.rate_providers');
    }

    protected function bootModule(): void
    {
        foreach ([
            Locale::class => Policies\LocalePolicy::class,
            Currency::class => Policies\CurrencyPolicy::class,
            ExchangeRate::class => Policies\ExchangeRatePolicy::class,
            Country::class => Policies\CountryPolicy::class,
            Region::class => Policies\CountryPolicy::class,
            Channel::class => Policies\ChannelPolicy::class,
            UnitOfMeasure::class => Policies\UnitOfMeasurePolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // Flush provider caches whenever reference data changes.
        Currency::saved(fn () => Cache::forget(DatabaseCurrencyProvider::CACHE_KEY));
        Currency::deleted(fn () => Cache::forget(DatabaseCurrencyProvider::CACHE_KEY));
        Locale::saved(fn () => Cache::forget(DatabaseLocaleProvider::CACHE_KEY));
        Locale::deleted(fn () => Cache::forget(DatabaseLocaleProvider::CACHE_KEY));

        $this->app['router']->aliasMiddleware('commerce.context', ResolveCommerceContext::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                foreach ((array) config('localization.rate_providers', ['cbr']) as $source) {
                    $provider = collect($this->app->tagged('localization.rate_providers'))
                        ->first(fn (ExchangeRateProvider $p): bool => $p->source() === $source);
                    if ($provider !== null) {
                        FetchExchangeRates::make()->handle($provider);
                    }
                }
            })->dailyAt('12:30')->name('localization:fetch-rates')->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([FetchExchangeRatesCommand::class]);
        }
    }
}
