<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Derived from is_active / anonymized_at, not stored.
 */
enum CustomerStatus: string implements HasColor, HasIcon, HasLabel
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Anonymized = 'anonymized';

    public function getLabel(): string
    {
        return __('customer::enums.customer_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'gray',
            self::Anonymized => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Active => Heroicon::OutlinedCheckCircle,
            self::Inactive => Heroicon::OutlinedPauseCircle,
            self::Anonymized => Heroicon::OutlinedShieldExclamation,
        };
    }
}
