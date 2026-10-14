<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure;

use Illuminate\Support\Facades\Cache;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Localization\Domain\Models\Locale;

/**
 * Core LocaleProvider backed by loc_locales (cached; flushed on change).
 */
final class DatabaseLocaleProvider implements LocaleProvider
{
    public const CACHE_KEY = 'localization:locales';

    public function active(): array
    {
        $data = $this->all();

        return $data['active'] === [] ? [$this->default()] : $data['active'];
    }

    public function default(): string
    {
        return $this->all()['default'] ?? (string) config('app.locale', 'en');
    }

    public function isRtl(string $locale): bool
    {
        return in_array($locale, $this->all()['rtl'], true);
    }

    /**
     * Fallback chain, e.g. de-AT → de → en (default).
     *
     * @return list<string>
     */
    public function fallbackChain(string $locale): array
    {
        $chain = [$locale];
        $fallbacks = $this->all()['fallbacks'];

        while (($next = $fallbacks[end($chain)] ?? null) !== null && ! in_array($next, $chain, true)) {
            $chain[] = $next;
        }

        if (! in_array($this->default(), $chain, true)) {
            $chain[] = $this->default();
        }

        return $chain;
    }

    /**
     * @return array{default: ?string, active: list<string>, rtl: list<string>, fallbacks: array<string, ?string>}
     */
    private function all(): array
    {
        return once(fn (): array => Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $locales = Locale::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('sort')->get();

            return [
                'default' => $locales->firstWhere('is_default', true)?->code,
                'active' => $locales->pluck('code')->values()->all(),
                'rtl' => $locales->where('is_rtl', true)->pluck('code')->values()->all(),
                'fallbacks' => $locales->pluck('fallback_code', 'code')->all(),
            ];
        }));
    }
}
