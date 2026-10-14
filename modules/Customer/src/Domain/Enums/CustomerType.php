<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum CustomerType: string implements HasColor, HasIcon, HasLabel
{
    case Person = 'person';
    case Business = 'business';

    public function getLabel(): string
    {
        return __('customer::enums.customer_type.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Person => 'info',
            self::Business => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Person => Heroicon::OutlinedUser,
            self::Business => Heroicon::OutlinedBuildingOffice2,
        };
    }
}
