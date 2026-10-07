<?php

declare(strict_types=1);

namespace Modules\Core\Modules;

use Modules\Core\Modules\Exceptions\ModuleDependencyException;

/**
 * Discovers modules, resolves which ones are enabled for this installation
 * and orders them so that every module boots after its dependencies.
 *
 * Enabling a module set per customer is the primary mechanism for assembling
 * a customer solution: MODULES_ENABLED=Catalog,Sales (dependencies are pulled in).
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleManifest> */
    private array $all = [];

    /** @var array<string, ModuleManifest>|null */
    private ?array $enabled = null;

    /**
     * @param  list<string>|'*'  $enabledNames
     * @param  list<string>  $disabledNames
     */
    public function __construct(
        private readonly string $modulesPath,
        private readonly array|string $enabledNames = '*',
        private readonly array $disabledNames = [],
    ) {
        foreach (glob($this->modulesPath.'/*/module.json') ?: [] as $file) {
            $manifest = ModuleManifest::fromFile($file);
            $this->all[$manifest->name] = $manifest;
        }
    }

    /**
     * @return array<string, ModuleManifest>
     */
    public function all(): array
    {
        return $this->all;
    }

    /**
     * Enabled modules in dependency (boot) order.
     *
     * @return array<string, ModuleManifest>
     */
    public function enabled(): array
    {
        return $this->enabled ??= $this->resolve();
    }

    public function isEnabled(string $name): bool
    {
        return isset($this->enabled()[$name]);
    }

    /**
     * Module seeders by convention: Modules\<Name>\Database\Seeders\<Name>Seeder.
     *
     * @return list<class-string>
     */
    public function seeders(): array
    {
        $seeders = [];

        foreach ($this->enabled() as $module) {
            $class = $module->namespace.'\\Database\\Seeders\\'.$module->name.'Seeder';
            if (class_exists($class)) {
                $seeders[] = $class;
            }
        }

        return $seeders;
    }

    public function get(string $name): ?ModuleManifest
    {
        return $this->all[$name] ?? null;
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function resolve(): array
    {
        $requested = $this->enabledNames === '*'
            ? array_keys($this->all)
            : array_values(array_unique([...$this->enabledNames, ...$this->coreModules()]));

        foreach ($this->disabledNames as $name) {
            if (($this->all[$name] ?? null)?->core) {
                throw ModuleDependencyException::coreModule($name);
            }
        }

        $requested = array_diff($requested, $this->disabledNames);

        $ordered = [];
        $visiting = [];

        foreach ($requested as $name) {
            $this->visit($name, $ordered, $visiting);
        }

        return $ordered;
    }

    /**
     * Depth-first topological sort that also pulls in transitive dependencies.
     *
     * @param  array<string, ModuleManifest>  $ordered
     * @param  array<string, true>  $visiting
     */
    private function visit(string $name, array &$ordered, array &$visiting): void
    {
        if (isset($ordered[$name])) {
            return;
        }

        $manifest = $this->all[$name] ?? throw ModuleDependencyException::missing($name);

        if (isset($visiting[$name])) {
            throw ModuleDependencyException::cycle([...array_keys($visiting), $name]);
        }

        $visiting[$name] = true;

        foreach ($manifest->dependsOn as $dependency) {
            if (in_array($dependency, $this->disabledNames, true)) {
                throw ModuleDependencyException::disabledDependency($dependency, $name);
            }

            $this->visit($dependency, $ordered, $visiting);
        }

        unset($visiting[$name]);
        $ordered[$name] = $manifest;
    }

    /**
     * @return list<string>
     */
    private function coreModules(): array
    {
        return array_values(array_map(
            fn (ModuleManifest $m): string => $m->name,
            array_filter($this->all, fn (ModuleManifest $m): bool => $m->core),
        ));
    }
}
