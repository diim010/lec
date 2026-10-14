<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum TaxAddressBasis: string implements HasLabel
{
    case Shipping = 'shipping';
    case Billing = 'billing';
    case Origin = 'origin';

    public function getLabel(): string
    {
        return __('localization::enums.tax_address_basis.'.$this->value);
    }
}
