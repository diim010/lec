<?php

use Modules\Core\Application\Action;
use Modules\Core\Domain\Events\DomainEvent;

arch('no debugging statements')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('module code is strictly typed')
    ->expect('Modules')
    ->toUseStrictTypes()
    ->ignoring('Modules\\*\\Database');

arch('domain events extend the Core base class')
    ->expect('Modules\\*\\Domain\\Events')
    ->classes()
    ->toExtend(DomainEvent::class)
    ->ignoring(['Modules\\Core\\Domain\\Events']);

arch('actions extend the Core Action base')
    ->expect('Modules\\*\\Application\\Actions')
    ->classes()
    ->toExtend(Action::class);

arch('domain layer does not depend on HTTP or Filament UI')
    ->expect('Modules\\*\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Filament\\Resources', 'Filament\\Forms', 'Filament\\Tables', 'Livewire']);
