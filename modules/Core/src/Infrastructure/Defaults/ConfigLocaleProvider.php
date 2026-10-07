<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Defaults;

use Modules\Core\Domain\Contracts\LocaleProvider;

final class ConfigLocaleProvider implements LocaleProvider
{
    public function active(): array
    {
        $locales = (array) config('app.content_locales', [config('app.locale', 'en')]);
        $default = $this->default();

        return array_values(array_unique([$default, ...$locales]));
    }

    public function default(): string
    {
        return (string) config('app.locale', 'en');
    }

    public function isRtl(string $locale): bool
    {
        return in_array($locale, ['ar', 'he', 'fa', 'ur'], true);
    }
}
