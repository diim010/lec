<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Data;

final readonly class CustomerGroupData
{
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public string $name,
        public bool $isB2b,
        public bool $isDefault,
    ) {}
}
