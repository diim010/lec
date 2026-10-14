<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

enum TaxCustomerType: string
{
    case Person = 'person';
    case Business = 'business';
}
