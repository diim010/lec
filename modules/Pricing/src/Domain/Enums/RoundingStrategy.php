<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * "Psychological" rounding of auto-converted prices (conversion.rounding.strategy).
 */
enum RoundingStrategy: string implements HasDescription, HasLabel
{
    case None = 'none';
    case Ending = 'ending';
    case Step = 'step';

    public function getLabel(): string
    {
        return __('pricing::enums.rounding.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('pricing::enums.rounding_hint.'.$this->value);
    }
}
