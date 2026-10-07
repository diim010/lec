<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Modules\ModuleRegistry;

/**
 * Registers the module registry and the service provider of every enabled module,
 * in dependency order. Must be listed before panel providers.
 */
class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(
            modulesPath: (string) config('modules.path', base_path('modules')),
            enabledNames: config('modules.enabled', '*'),
            disabledNames: config('modules.disabled', []),
        ));

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $module) {
            $this->app->register($module->provider);
        }
    }
}
