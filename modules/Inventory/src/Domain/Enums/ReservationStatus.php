<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ReservationStatus: string implements HasColor, HasIcon, HasLabel
{
    case Active = 'active';
    case Released = 'released';
    case Consumed = 'consumed';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return __('inventory::enums.reservation_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Consumed => 'success',
            self::Released, self::Expired => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Active => Heroicon::OutlinedLockClosed,
            self::Consumed => Heroicon::OutlinedCheckCircle,
            self::Released => Heroicon::OutlinedLockOpen,
            self::Expired => Heroicon::OutlinedClock,
        };
    }
}
