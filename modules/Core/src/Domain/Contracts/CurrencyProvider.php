<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Contracts;

/**
 * Currencies of the installation. Core binds a config-based default;
 * the Localization module rebinds it to loc_currencies.
 */
interface CurrencyProvider
{
    public function base(): string;

    /**
     * @return array<string, string> code => label
     */
    public function activeOptions(): array;

    public function decimals(string $currency): int;
}
