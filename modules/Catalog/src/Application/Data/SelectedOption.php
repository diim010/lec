<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Core\Domain\Money\Money;

final readonly class SelectedOption implements \JsonSerializable
{
    /**
     * @param  string|list<string>  $value  value code(s) or the raw entered value
     * @param  string|list<string>  $valueLabel
     */
    public function __construct(
        public string $code,
        public string $label,
        public string|array $value,
        public string|array $valueLabel,
        public ?Money $priceModifier = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code,
            'label' => $this->label,
            'value' => $this->value,
            'value_label' => $this->valueLabel,
            'price_modifier' => $this->priceModifier,
        ];
    }
}
