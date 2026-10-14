<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

final readonly class AvailabilityData implements \JsonSerializable
{
    public function __construct(
        public string $availableQuantity,
        public bool $inStock,
        public bool $backorderable = false,
    ) {}

    /**
     * @return array{available_quantity: string, in_stock: bool, backorderable: bool}
     */
    public function jsonSerialize(): array
    {
        return ['available_quantity' => $this->availableQuantity, 'in_stock' => $this->inStock, 'backorderable' => $this->backorderable];
    }
}
