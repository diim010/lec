<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum OptionType: string implements HasIcon, HasLabel
{
    case Select = 'select';
    case Radio = 'radio';
    case Swatch = 'swatch';
    case Checkbox = 'checkbox';
    case Text = 'text';
    case Number = 'number';
    case File = 'file';
    case Date = 'date';

    public function getLabel(): string
    {
        return __('catalog::enums.option_type.'.$this->value);
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Select => Heroicon::OutlinedListBullet,
            self::Radio => Heroicon::OutlinedCheckCircle,
            self::Swatch => Heroicon::OutlinedSwatch,
            self::Checkbox => Heroicon::OutlinedCheckBadge,
            self::Text => Heroicon::OutlinedPencilSquare,
            self::Number => Heroicon::OutlinedCalculator,
            self::File => Heroicon::OutlinedArrowUpTray,
            self::Date => Heroicon::OutlinedCalendarDays,
        };
    }

    /** Options with a predefined list of values (can generate variants). */
    public function hasValues(): bool
    {
        return in_array($this, [self::Select, self::Radio, self::Swatch, self::Checkbox], true);
    }

    public function isMultiple(): bool
    {
        return $this === self::Checkbox;
    }
}
