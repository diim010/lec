<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class WarehouseData
{
    /**
     * @param  array<string, string>  $name  locale => name
     * @param  array<string, string|null>  $address
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public array $name,
        public string $countryCode,
        public string $timezone,
        public int $priority,
        public bool $isActive,
        public bool $isDefault,
        public array $address,
    ) {}
}
