<?php

declare(strict_types=1);

namespace Modules\Core\Application;

/**
 * A single use-case. Actions are the only place business logic lives and are
 * shared by Filament pages, API controllers, jobs and console commands.
 *
 * Subclasses implement a typed handle(...) method; resolve via the container
 * to get dependencies injected: SomeAction::make()->handle(...).
 */
abstract class Action
{
    public static function make(): static
    {
        return app(static::class);
    }
}
