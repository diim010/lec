<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use JsonSerializable;
use Modules\Core\Domain\Money\Money;

/**
 * A price rule that changed the unit price; `effect` is negative for discounts.
 */
final readonly class AppliedPriceRule implements JsonSerializable
{
    public function __construct(
        public int $ruleId,
        public string $publicId,
        public string $name,
        public string $type,
        public Money $effect,
    ) {}

    /**
     * @return array{id: string, name: string, type: string, effect: Money}
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->publicId, 'name' => $this->name, 'type' => $this->type, 'effect' => $this->effect];
    }
}
