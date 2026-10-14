<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * One taxable line. `amount` is net or gross depending on the document price mode, already after
 * line-level discounts; `discount` is the part of a document discount allocated to this line.
 */
final readonly class TaxableLine
{
    public function __construct(
        public string $key,
        public string $taxClassCode,
        public Money $amount,
        public ?Money $discount = null,
        public string $quantity = '1',
    ) {}

    public function taxableAmount(): Money
    {
        $base = $this->discount === null ? $this->amount : $this->amount->minus($this->discount);

        return $base->isNegative() ? Money::zero($this->amount->currency, $this->amount->scale) : $base;
    }
}
