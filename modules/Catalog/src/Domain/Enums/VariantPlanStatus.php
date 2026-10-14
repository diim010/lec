<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum VariantPlanStatus: string implements HasColor, HasIcon, HasLabel
{
    case New = 'new';
    case Exists = 'exists';
    case Excluded = 'excluded';

    public function getLabel(): string
    {
        return __('catalog::enums.variant_plan.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Exists => 'gray',
            self::Excluded => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::New => Heroicon::OutlinedPlusCircle,
            self::Exists => Heroicon::OutlinedCheckCircle,
            self::Excluded => Heroicon::OutlinedNoSymbol,
        };
    }
}
