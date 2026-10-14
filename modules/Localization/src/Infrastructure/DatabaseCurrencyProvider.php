<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure;

use Illuminate\Support\Facades\Cache;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Infrastructure\Defaults\ConfigCurrencyProvider;
use Modules\Localization\Domain\Models\Currency;

/**
 * Core CurrencyProvider backed by loc_currencies (cached; flushed on change).
 */
final class DatabaseCurrencyProvider implements CurrencyProvider
{
    public const CACHE_KEY = 'localization:currencies';

    public function base(): string
    {
        return $this->all()['base'] ?? (string) config('app.base_currency', 'RUB');
    }

    public function activeOptions(): array
    {
        return $this->all()['active'];
    }

    public function decimals(string $currency): int
    {
        return $this->all()['decimals'][strtoupper($currency)]
            ?? (new ConfigCurrencyProvider)->decimals($currency);
    }

    /**
     * @return array{base: ?string, active: array<string, string>, decimals: array<string, int>}
     */
    private function all(): array
    {
        return once(fn (): array => Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $currencies = Currency::query()->orderBy('sort')->orderBy('code')->get();

            return [
                'base' => $currencies->firstWhere('is_base', true)?->code,
                'active' => $currencies->where('is_active', true)
                    ->mapWithKeys(fn (Currency $c): array => [$c->code => "{$c->code} · {$c->symbol}"])->all(),
                'decimals' => $currencies->mapWithKeys(fn (Currency $c): array => [$c->code => $c->decimals])->all(),
            ];
        }));
    }
}
