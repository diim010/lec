<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Outbox;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Registry of integration events, filled by module providers. Used to resolve
 * webhook aliases and to offer event subscriptions in the admin panel.
 */
final class EventCatalog
{
    /** @var array<string, class-string<DomainEvent>> */
    private array $events = [];

    /**
     * @param  class-string<DomainEvent>  ...$classes
     */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            $this->events[$class::eventName()] = $class;
        }
    }

    /**
     * @return class-string<DomainEvent>|null
     */
    public function classFor(string $name): ?string
    {
        return $this->events[$name] ?? null;
    }

    /**
     * @return array<string, string> webhook alias => event name
     */
    public function webhookAliases(): array
    {
        $aliases = [];
        foreach ($this->events as $name => $class) {
            if (($alias = $class::webhookAlias()) !== null) {
                $aliases[$alias] = $name;
            }
        }
        ksort($aliases);

        return $aliases;
    }
}
