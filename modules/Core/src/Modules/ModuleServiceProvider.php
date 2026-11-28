<?php

declare(strict_types=1);

namespace Modules\Core\Modules;

use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Filament\Dashboard\Attention\AttentionSource;

/**
 * Base provider every module extends. Wires the conventional module layout:
 *
 *   database/migrations, lang/, routes/api.php, src/Filament/{Resources,Pages,Widgets,Clusters}
 *
 * Modules override the hooks (permissions(), configurePanel(), ...) instead of
 * touching application-level providers.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract public function moduleName(): string;

    /**
     * Permission names this module defines, e.g. ['catalog.products.view', ...].
     * Used both for Filament policies and Sanctum token abilities.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return [];
    }

    /**
     * Sources contributing actionable rows to the dashboard's "needs attention" widget.
     *
     * @return list<class-string<AttentionSource>>
     */
    public function attentionSources(): array
    {
        return [];
    }

    /**
     * Hook to add module-specific panel configuration (render hooks, nav items...).
     */
    public function configurePanel(Panel $panel): void {}

    public function boot(): void
    {
        $manifest = $this->manifest();

        if (is_dir($migrations = $manifest->path('database/migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }

        if (is_dir($lang = $manifest->path('lang'))) {
            $this->loadTranslationsFrom($lang, $this->translationNamespace());
            $this->loadJsonTranslationsFrom($lang);
        }

        if (is_file($routes = $manifest->path('routes/api.php')) && ! $this->app->routesAreCached()) {
            Route::prefix('api/v1')
                ->middleware('api')
                ->as('api.v1.')
                ->group($routes);
        }

        $this->bootModule();
    }

    protected function bootModule(): void {}

    public function translationNamespace(): string
    {
        return strtolower($this->moduleName());
    }

    public function manifest(): ModuleManifest
    {
        return $this->app->make(ModuleRegistry::class)->get($this->moduleName())
            ?? throw new \LogicException("Module manifest for [{$this->moduleName()}] not found.");
    }
}
