<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

final readonly class TaxZoneData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public int $priority,
        public int $specificity,
    ) {}
}
