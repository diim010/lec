<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Brick\Math\BigDecimal;

/**
 * A rate as applied to a line after rule evaluation. `rate` is what is charged; `listRate` is the
 * rate embedded in an inclusive price (they differ when a rule zeroes a normally taxed line, so the
 * VAT can be removed from a tax-inclusive price).
 */
final readonly class EffectiveRate
{
    /**
     * @param  array<string, string>  $name
     */
    public function __construct(
        public ?int $rateId,
        public string $code,
        public array $name,
        public string $rate,
        public string $listRate,
        public bool $compound,
        public ?int $ruleId = null,
        public bool $reverseCharge = false,
    ) {}

    public function withRule(TaxRuleOutcome $outcome, ?int $ruleId): self
    {
        return new self($this->rateId, $this->code, $this->name, $outcome->rate, $this->listRate, $this->compound, $ruleId, $outcome->reverseCharge);
    }

    public function chargesTax(): bool
    {
        return BigDecimal::of($this->rate)->isPositive();
    }

    public function signature(): string
    {
        return implode('|', [$this->rateId ?? $this->code, $this->rate, $this->listRate, (int) $this->compound, $this->ruleId ?? 0, (int) $this->reverseCharge]);
    }
}
