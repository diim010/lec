<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Core\Domain\Money\Money;

final readonly class ResolvedConfiguration implements \JsonSerializable
{
    /**
     * @param  list<SelectedOption>  $options
     * @param  list<OptionError>  $errors
     * @param  array<string, OptionState>  $optionStates  keyed by option code
     * @param  list<OptionPriceModifier>  $priceModifiers
     */
    public function __construct(
        public bool $isValid,
        public ?int $variantId,
        public ?string $variantPublicId,
        public ?string $sku,
        public array $options,
        public array $errors,
        public array $optionStates,
        public array $priceModifiers,
        public ?Money $unitPrice,
        public ?Money $compareAtPrice,
        public int $weightGrams,
        public ?AvailabilityData $availability,
        public string $configurationHash,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'is_valid' => $this->isValid,
            'variant_id' => $this->variantPublicId,
            'sku' => $this->sku,
            'options' => $this->options,
            'errors' => $this->errors,
            'option_states' => $this->optionStates,
            'unit_price' => $this->unitPrice,
            'compare_at_price' => $this->compareAtPrice,
            'weight_grams' => $this->weightGrams,
            'availability' => $this->availability,
            'configuration_hash' => $this->configurationHash,
        ];
    }
}
