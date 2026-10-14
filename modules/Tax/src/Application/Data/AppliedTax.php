<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\Money;

/**
 * A tax applied to a line. Serialisable as the line's `tax_snapshot` (ADR-0006 §8) so that
 * documents stay reproducible after rates change.
 */
final readonly class AppliedTax implements JsonSerializable
{
    /**
     * @param  array<string, string>  $name
     */
    public function __construct(
        public ?int $rateId,
        public string $code,
        public array $name,
        public string $rate,
        public bool $compound,
        public Money $base,
        public Money $amount,
        public ?int $ruleId = null,
        public bool $reverseCharge = false,
    ) {}

    /**
     * @return array{rate_id: ?int, code: string, name: array<string, string>, rate: string, compound: bool, base_amount: string, tax_amount: string, rule_id: ?int, reverse_charge: bool}
     */
    public function toSnapshot(): array
    {
        return [
            'rate_id' => $this->rateId,
            'code' => $this->code,
            'name' => $this->name,
            'rate' => $this->rate,
            'compound' => $this->compound,
            'base_amount' => (string) $this->base->minor,
            'tax_amount' => (string) $this->amount->minor,
            'rule_id' => $this->ruleId,
            'reverse_charge' => $this->reverseCharge,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public static function fromSnapshot(array $snapshot, string $currency): self
    {
        return new self(
            rateId: isset($snapshot['rate_id']) ? (int) $snapshot['rate_id'] : null,
            code: (string) $snapshot['code'],
            name: (array) ($snapshot['name'] ?? []),
            rate: (string) $snapshot['rate'],
            compound: (bool) ($snapshot['compound'] ?? false),
            base: Money::ofMinor((int) $snapshot['base_amount'], $currency),
            amount: Money::ofMinor((int) $snapshot['tax_amount'], $currency),
            ruleId: isset($snapshot['rule_id']) ? (int) $snapshot['rule_id'] : null,
            reverseCharge: (bool) ($snapshot['reverse_charge'] ?? false),
        );
    }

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
            'compound' => $this->compound,
            'base' => $this->base,
            'amount' => $this->amount,
            'rule_id' => $this->ruleId,
            'reverse_charge' => $this->reverseCharge,
        ];
    }
}
