<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum AddressType: string implements HasLabel
{
    case Billing = 'billing';
    case Shipping = 'shipping';

    public function getLabel(): string
    {
        return __('customer::enums.address_type.'.$this->value);
    }

    public function column(): string
    {
        return 'is_default_'.$this->value;
    }
}
