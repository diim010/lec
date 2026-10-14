<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ProductType: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case Simple = 'simple';
    case Configurable = 'configurable';
    case Bundle = 'bundle';
    case Service = 'service';

    public function getLabel(): string
    {
        return __('catalog::enums.product_type.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('catalog::enums.product_type_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Configurable, self::Bundle => 'info',
            self::Simple, self::Service => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Simple => Heroicon::OutlinedCube,
            self::Configurable => Heroicon::OutlinedAdjustmentsHorizontal,
            self::Bundle => Heroicon::OutlinedRectangleStack,
            self::Service => Heroicon::OutlinedWrench,
        };
    }

    /** Products with exactly one, automatically managed default variant. */
    public function hasSingleVariant(): bool
    {
        return in_array($this, [self::Simple, self::Service], true);
    }

    public function supportsOptions(): bool
    {
        return in_array($this, [self::Configurable, self::Bundle], true);
    }
}
