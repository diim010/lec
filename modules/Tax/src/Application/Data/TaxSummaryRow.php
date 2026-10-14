<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\Money;

/**
 * Tax grouped by rate for the document footer (`tax_summary`).
 */
final readonly class TaxSummaryRow implements JsonSerializable
{
    /**
     * @param  array<string, string>  $name
     */
    public function __construct(
        public ?int $rateId,
        public string $code,
        public array $name,
        public string $rate,
        public Money $base,
        public Money $amount,
        public bool $reverseCharge = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'rate_id' => $this->rateId,
            'code' => $this->code,
            'name' => $this->name,
            'rate' => $this->rate,
            'base' => $this->base,
            'amount' => $this->amount,
            'reverse_charge' => $this->reverseCharge,
        ];
    }
}
