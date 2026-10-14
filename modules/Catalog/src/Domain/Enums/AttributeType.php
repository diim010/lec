<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum AttributeType: string implements HasIcon, HasLabel
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Boolean = 'boolean';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Date = 'date';
    case Color = 'color';

    public function getLabel(): string
    {
        return __('catalog::enums.attribute_type.'.$this->value);
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Text, self::Textarea => Heroicon::OutlinedPencilSquare,
            self::Number => Heroicon::OutlinedCalculator,
            self::Boolean => Heroicon::OutlinedCheckCircle,
            self::Select, self::Multiselect => Heroicon::OutlinedListBullet,
            self::Date => Heroicon::OutlinedCalendarDays,
            self::Color => Heroicon::OutlinedSwatch,
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Select, self::Multiselect], true);
    }
}
