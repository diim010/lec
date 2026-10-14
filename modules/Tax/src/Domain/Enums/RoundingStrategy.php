<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

enum RoundingStrategy: string
{
    case PerLine = 'per_line';
    case PerDocument = 'per_document';
}
