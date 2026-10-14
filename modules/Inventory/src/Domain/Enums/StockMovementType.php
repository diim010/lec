<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Kinds of on-hand movements. Reservations are not movements: they only move `reserved`
 * and live in inv_reservations, so on_hand = sum of movements stays exact.
 */
enum StockMovementType: string implements HasColor, HasIcon, HasLabel
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Adjustment = 'adjustment';
    case Return = 'return';
    case Count = 'count';

    public function getLabel(): string
    {
        return __('inventory::enums.movement_type.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Receipt, self::Return => 'success',
            self::Issue => 'danger',
            self::TransferIn, self::TransferOut => 'info',
            self::Adjustment, self::Count => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Receipt => Heroicon::OutlinedArrowDownTray,
            self::Issue => Heroicon::OutlinedArrowUpTray,
            self::TransferIn, self::TransferOut => Heroicon::OutlinedArrowsRightLeft,
            self::Adjustment => Heroicon::OutlinedAdjustmentsHorizontal,
            self::Return => Heroicon::OutlinedArrowUturnLeft,
            self::Count => Heroicon::OutlinedClipboardDocumentCheck,
        };
    }

    /**
     * Movements an operator may post as a correction of a previous one.
     */
    public function isReversible(): bool
    {
        return in_array($this, [self::Adjustment, self::Count], true);
    }
}
