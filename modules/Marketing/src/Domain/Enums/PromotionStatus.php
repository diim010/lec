<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PromotionStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Paused = 'paused';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return __('marketing::enums.promotion_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Scheduled => 'info',
            self::Paused => 'warning',
            self::Expired => 'danger',
        };
    }
}
