<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\PriceModifierType;

/**
 * A value of a product option as allowed on this product (inherited/overridden modifiers already merged).
 */
final readonly class OptionValueDefinition
{
    /**
     * @param  array<string, string>  $label  locale => text
     * @param  array<string, string>  $priceAmounts  currency => minor units (string)
     */
    public function __construct(
        public int $id,
        public string $code,
        public array $label,
        public ?string $swatch,
        public PriceModifierType $priceType,
        public ?string $pricePercent,
        public array $priceAmounts,
        public int $weightGrams,
        public ?string $skuSuffix,
        public bool $isDefault,
    ) {}

    public function labelFor(string $locale, string $fallback = 'en'): string
    {
        $labels = $this->label;

        return $labels[$locale] ?? $labels[$fallback] ?? (string) (reset($labels) ?: $this->code);
    }
}
