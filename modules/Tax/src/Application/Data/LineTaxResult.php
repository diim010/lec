<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\Money;

final readonly class LineTaxResult implements JsonSerializable
{
    /**
     * @param  list<AppliedTax>  $taxes
     */
    public function __construct(
        public Money $net,
        public Money $tax,
        public Money $gross,
        public array $taxes = [],
    ) {}

    /**
     * Snapshot to store on the order/invoice line.
     *
     * @return list<array<string, mixed>>
     */
    public function snapshot(): array
    {
        return array_map(fn (AppliedTax $t): array => $t->toSnapshot(), $this->taxes);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['net' => $this->net, 'tax' => $this->tax, 'gross' => $this->gross, 'taxes' => $this->taxes];
    }
}
