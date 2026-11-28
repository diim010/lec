<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum PromotionActionType: string implements HasLabel
{
    case PercentOff = 'percent_off';
    case FixedOff = 'fixed_off';
    case FreeShipping = 'free_shipping';

    public function getLabel(): string
    {
        return __('marketing::enums.action_type.'.$this->value);
    }
}
