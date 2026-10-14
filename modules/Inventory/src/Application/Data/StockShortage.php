<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Data;

final readonly class StockShortage implements \JsonSerializable
{
    public function __construct(
        public ?int $lineId,
        public int $variantId,
        public string $requested,
        public string $available,
    ) {}

    /**
     * @return array{line_id: int|null, variant_id: int, requested: string, available: string}
     */
    public function jsonSerialize(): array
    {
        return ['line_id' => $this->lineId, 'variant_id' => $this->variantId, 'requested' => $this->requested, 'available' => $this->available];
    }
}
