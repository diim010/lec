<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

enum TaxIdStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Unavailable = 'unavailable';
}
