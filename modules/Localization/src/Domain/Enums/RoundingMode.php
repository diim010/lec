<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Enums;

use Brick\Math\RoundingMode as BrickRoundingMode;
use Filament\Support\Contracts\HasLabel;

enum RoundingMode: string implements HasLabel
{
    case HalfUp = 'half_up';
    case HalfEven = 'half_even';
    case Up = 'up';
    case Down = 'down';

    public function getLabel(): string
    {
        return __('localization::enums.rounding_mode.'.$this->value);
    }

    public function toBrick(): BrickRoundingMode
    {
        return match ($this) {
            self::HalfUp => BrickRoundingMode::HalfUp,
            self::HalfEven => BrickRoundingMode::HalfEven,
            self::Up => BrickRoundingMode::Up,
            self::Down => BrickRoundingMode::Down,
        };
    }
}
