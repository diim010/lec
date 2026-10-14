<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum TaxRuleType: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case ReverseCharge = 'reverse_charge';
    case Exemption = 'exemption';
    case RateOverride = 'rate_override';
    case ExportZero = 'export_zero';

    public function getLabel(): string
    {
        return __('tax::enums.rule_type.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('tax::enums.rule_type_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ReverseCharge => 'primary',
            self::Exemption => 'warning',
            self::RateOverride => 'info',
            self::ExportZero => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::ReverseCharge => Heroicon::OutlinedArrowsRightLeft,
            self::Exemption => Heroicon::OutlinedShieldCheck,
            self::RateOverride => Heroicon::OutlinedAdjustmentsHorizontal,
            self::ExportZero => Heroicon::OutlinedGlobeAlt,
        };
    }

    public function isReverseCharge(): bool
    {
        return $this === self::ReverseCharge;
    }
}
