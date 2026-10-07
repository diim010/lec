<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Fixtures;

use Modules\Core\Domain\Events\DomainEvent;

final class ThingHappened extends DomainEvent
{
    public function __construct(public readonly int $thingId)
    {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'test.thing.happened';
    }

    public static function webhookAlias(): ?string
    {
        return 'thing.happened';
    }

    public function aggregateType(): string
    {
        return 'test.thing';
    }

    public function aggregateId(): int
    {
        return $this->thingId;
    }

    public function payload(): array
    {
        return ['thing_id' => $this->thingId];
    }
}
