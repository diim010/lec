<?php

declare(strict_types=1);

namespace Modules\Core\Modules\Exceptions;

use RuntimeException;

final class ModuleDependencyException extends RuntimeException
{
    public static function missing(string $name): self
    {
        return new self("Module [{$name}] is required but was not found in modules/.");
    }

    /**
     * @param  list<string>  $path
     */
    public static function cycle(array $path): self
    {
        return new self('Circular module dependency: '.implode(' -> ', $path).'.');
    }

    public static function disabledDependency(string $dependency, ?string $requiredBy = null): self
    {
        $by = $requiredBy ? " required by [{$requiredBy}]" : '';

        return new self("Module [{$dependency}]{$by} is explicitly disabled.");
    }

    public static function coreModule(string $name): self
    {
        return new self("Module [{$name}] is a core module and cannot be disabled.");
    }
}
