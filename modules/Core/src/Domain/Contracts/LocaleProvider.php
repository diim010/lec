<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Contracts;

/**
 * Content locales of the installation. Core binds a config-based default;
 * the Localization module rebinds it to the loc_locales table.
 */
interface LocaleProvider
{
    /**
     * Active content locales, default first.
     *
     * @return list<string>
     */
    public function active(): array;

    public function default(): string;

    public function isRtl(string $locale): bool;
}
