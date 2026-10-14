<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Core\Domain\Money\Money;

/**
 * Price effect of one selected option value. Fixed modifiers carry money in the context currency;
 * percent modifiers apply to the base unit price. Pricing implementations call applyTo().
 */
final readonly class OptionPriceModifier implements \JsonSerializable
{
    public function __construct(
        public string $option,
        public string $value,
        public PriceModifierType $type,
        public ?Money $fixed = null,
        public ?string $percent = null,
    ) {}

    public function isNone(): bool
    {
        return $this->type === PriceModifierType::None || ($this->fixed === null && $this->percent === null);
    }

    /**
     * Money added to (or removed from) $base by this modifier.
     */
    public function amountFor(Money $base): Money
    {
        return match (true) {
            $this->type === PriceModifierType::Fixed && $this->fixed !== null => $this->fixed,
            $this->type === PriceModifierType::Percent && $this->percent !== null => $base->percentage($this->percent),
            default => Money::zero($base->currency, $base->scale),
        };
    }

    public function applyTo(Money $base): Money
    {
        return $base->plus($this->amountFor($base));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['option' => $this->option, 'value' => $this->value, 'type' => $this->type->value, 'fixed' => $this->fixed, 'percent' => $this->percent];
    }
}
