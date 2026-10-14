<?php

declare(strict_types=1);

namespace Modules\Localization\Application\Data;

use Modules\Localization\Domain\Enums\ChannelType;
use Modules\Localization\Domain\Enums\TaxAddressBasis;
use Modules\Localization\Domain\Enums\TaxMode;

final readonly class ChannelData
{
    /**
     * @param  list<string>  $locales
     * @param  list<string>  $currencies
     * @param  list<string>  $countryCodes
     * @param  array<string, mixed>|null  $originAddress
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public string $name,
        public ChannelType $type,
        public string $defaultLocale,
        public array $locales,
        public string $defaultCurrency,
        public array $currencies,
        public TaxMode $taxMode,
        public TaxAddressBasis $taxAddressBasis,
        public array $countryCodes,
        public ?array $originAddress,
    ) {}

    public function supportsLocale(string $locale): bool
    {
        return in_array($locale, $this->locales, true);
    }

    public function supportsCurrency(string $currency): bool
    {
        return in_array($currency, $this->currencies, true);
    }
}
