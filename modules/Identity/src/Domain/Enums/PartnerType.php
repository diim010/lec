<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum PartnerType: string implements HasColor, HasIcon, HasLabel
{
    case Dealer = 'dealer';
    case Distributor = 'distributor';
    case SalesRep = 'sales-rep';

    public function getLabel(): string
    {
        return __('identity::enums.partner_type.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dealer => 'info',
            self::Distributor => 'warning',
            self::SalesRep => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Dealer => Heroicon::OutlinedBuildingStorefront,
            self::Distributor => Heroicon::OutlinedBuildingOffice2,
            self::SalesRep => Heroicon::OutlinedUserCircle,
        };
    }
}
