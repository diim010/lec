<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnitDimension: string implements HasLabel
{
    case Count = 'count';
    case Mass = 'mass';
    case Length = 'length';
    case Volume = 'volume';
    case Area = 'area';
    case Time = 'time';

    public function getLabel(): string
    {
        return __('localization::enums.dimension.'.$this->value);
    }
}
