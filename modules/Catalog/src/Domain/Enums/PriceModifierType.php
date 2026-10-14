<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum PriceModifierType: string implements HasLabel
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function getLabel(): string
    {
        return __('catalog::enums.price_modifier.'.$this->value);
    }
}
