<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * What happens when demand exceeds stock: `deny` (default) refuses the reservation, `allow`
 * lets reserved and on-hand go below zero (pre-order, made-to-order, untracked goods).
 */
enum BackorderPolicy: string implements HasColor, HasDescription, HasLabel
{
    case Deny = 'deny';
    case Allow = 'allow';

    public function getLabel(): string
    {
        return __('inventory::enums.backorder_policy.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('inventory::enums.backorder_policy_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Deny => 'gray',
            self::Allow => 'warning',
        };
    }
}
