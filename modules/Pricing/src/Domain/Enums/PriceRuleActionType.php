<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum PriceRuleActionType: string implements HasColor, HasDescription, HasLabel
{
    case PercentOff = 'percent_off';
    case FixedOff = 'fixed_off';
    case FixedPrice = 'fixed_price';
    case TierTable = 'tier_table';

    public function getLabel(): string
    {
        return __('pricing::enums.rule_action.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('pricing::enums.rule_action_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PercentOff, self::TierTable => 'success',
            self::FixedOff => 'warning',
            self::FixedPrice => 'info',
        };
    }
}
