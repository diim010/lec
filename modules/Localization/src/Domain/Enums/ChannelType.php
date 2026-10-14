<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ChannelType: string implements HasColor, HasIcon, HasLabel
{
    case Storefront = 'storefront';
    case B2BPortal = 'b2b_portal';
    case Marketplace = 'marketplace';
    case Pos = 'pos';

    public function getLabel(): string
    {
        return __('localization::enums.channel_type.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Storefront => 'info',
            self::B2BPortal => 'warning',
            self::Marketplace, self::Pos => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Storefront => Heroicon::OutlinedBuildingStorefront,
            self::B2BPortal => Heroicon::OutlinedBuildingOffice2,
            self::Marketplace => Heroicon::OutlinedGlobeAlt,
            self::Pos => Heroicon::OutlinedCreditCard,
        };
    }
}
