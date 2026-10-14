<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum TaxClassKind: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case Standard = 'standard';
    case Reduced = 'reduced';
    case Zero = 'zero';
    case Exempt = 'exempt';
    case Shipping = 'shipping';

    public function getLabel(): string
    {
        return __('tax::enums.class_kind.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('tax::enums.class_kind_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Standard => 'primary',
            self::Reduced => 'info',
            self::Zero => 'gray',
            self::Exempt => 'warning',
            self::Shipping => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Standard => Heroicon::OutlinedReceiptPercent,
            self::Reduced => Heroicon::OutlinedArrowTrendingDown,
            self::Zero => Heroicon::OutlinedMinusCircle,
            self::Exempt => Heroicon::OutlinedShieldCheck,
            self::Shipping => Heroicon::OutlinedTruck,
        };
    }

    /**
     * Exempt goods are outside the tax base: configured rates are ignored.
     */
    public function isTaxable(): bool
    {
        return $this !== self::Exempt;
    }
}
