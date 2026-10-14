<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum TaxMode: string implements HasDescription, HasLabel
{
    case Inclusive = 'inclusive';
    case Exclusive = 'exclusive';

    public function getLabel(): string
    {
        return __('localization::enums.tax_mode.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('localization::enums.tax_mode_hint.'.$this->value);
    }
}
