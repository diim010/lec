<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum PriceListType: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case Retail = 'retail';
    case Wholesale = 'wholesale';
    case Contract = 'contract';
    case Customer = 'customer';

    public function getLabel(): string
    {
        return __('pricing::enums.list_type.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('pricing::enums.list_type_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Retail => 'gray',
            self::Wholesale => 'info',
            self::Contract => 'warning',
            self::Customer => 'primary',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Retail => Heroicon::OutlinedShoppingBag,
            self::Wholesale => Heroicon::OutlinedBuildingStorefront,
            self::Contract => Heroicon::OutlinedDocumentCheck,
            self::Customer => Heroicon::OutlinedUser,
        };
    }
}
