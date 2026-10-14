<?php

declare(strict_types=1);

namespace Modules\Core\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Console\MakeModuleCommand;
use Modules\Core\Console\ModuleBoundariesCommand;
use Modules\Core\Console\ModuleListCommand;
use Modules\Core\Console\RelayOutboxCommand;
use Modules\Core\Domain\Context\ContextResolver;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Core\Http\Middleware\EnsureIdempotency;
use Modules\Core\Infrastructure\Defaults\ConfigCurrencyProvider;
use Modules\Core\Infrastructure\Defaults\ConfigLocaleProvider;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Core\Infrastructure\Outbox\Outbox;
use Modules\Core\Infrastructure\Outbox\RelayOutbox;
use Modules\Core\Infrastructure\Sequences\DocumentNumberGenerator;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpoint;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpointPolicy;
use Modules\Core\Modules\ModuleServiceProvider;

final class CoreServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Core';
    }

    public function permissions(): array
    {
        return Permissions::crud('core.webhooks');
    }

    public function register(): void
    {
        $this->app->scoped(ContextResolver::class);
        $this->app->singleton(EventCatalog::class);
        $this->app->singleton(Outbox::class);
        $this->app->singleton(DocumentNumberGenerator::class);
        // Defaults; the Localization module rebinds these to database-backed providers.
        $this->app->singletonIf(LocaleProvider::class, ConfigLocaleProvider::class);
        $this->app->singletonIf(CurrencyProvider::class, ConfigCurrencyProvider::class);
    }

    protected function bootModule(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Module models: Modules\<Name>\Domain\Models\<Model> → Modules\<Name>\Database\Factories\<Model>Factory
        Factory::guessFactoryNamesUsing(fn (string $model): string => preg_replace(
            '/^Modules\\\\(\w+)\\\\Domain\\\\Models\\\\(\w+)$/',
            'Modules\\\\$1\\\\Database\\\\Factories\\\\$2Factory',
            $model,
        ) ?? $model.'Factory');

        $this->app['router']->aliasMiddleware('idempotent', EnsureIdempotency::class);

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute((int) config('app.api_rate_limit', 120))
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        Gate::policy(WebhookEndpoint::class, WebhookEndpointPolicy::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new RelayOutbox)->everyMinute()->name('core:outbox-relay');
            $schedule->call(fn () => RelayOutbox::sweepDueDeliveries())->everyFiveMinutes()->name('core:webhook-sweeper');
            $schedule->command('model:prune')->daily();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ModuleListCommand::class, MakeModuleCommand::class, ModuleBoundariesCommand::class, RelayOutboxCommand::class]);
        }
    }
}
