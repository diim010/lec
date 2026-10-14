<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\Money;

final readonly class TaxResult implements JsonSerializable
{
    /**
     * @param  array<string, LineTaxResult>  $lines  keyed by TaxableLine::$key (shipping included)
     * @param  list<TaxSummaryRow>  $summary
     * @param  list<array<string, string>>  $legalNotes  translations: locale => text
     */
    public function __construct(
        public Money $taxTotal,
        public Money $netTotal,
        public Money $grossTotal,
        public array $lines,
        public array $summary,
        public array $legalNotes,
        public bool $reverseCharge,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'tax_total' => $this->taxTotal,
            'net_total' => $this->netTotal,
            'gross_total' => $this->grossTotal,
            'reverse_charge' => $this->reverseCharge,
            'lines' => $this->lines,
            'summary' => $this->summary,
            'legal_notes' => $this->legalNotes,
        ];
    }
}
