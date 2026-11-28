<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum PromotionMatchMode: string implements HasLabel
{
    case All = 'all';
    case Any = 'any';

    public function getLabel(): string
    {
        return __('marketing::enums.match_mode.'.$this->value);
    }
}
