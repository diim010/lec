<?php

declare(strict_types=1);

namespace Modules\Localization\Application\Actions;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;
use Modules\Localization\Domain\Models\Currency;

/**
 * Pulls rates from a provider for active currencies and upserts them (idempotent per day).
 */
final class FetchExchangeRates extends Action
{
    /**
     * @return int number of rates stored
     */
    public function handle(ExchangeRateProvider $provider, ?DateTimeImmutable $date = null): int
    {
        $date ??= new DateTimeImmutable('today');
        $active = Currency::query()->where('is_active', true)->pluck('code')->all();

        if (! in_array($provider->base(), $active, true)) {
            return 0;
        }

        $rows = [];
        foreach ($provider->fetch($date) as $rate) {
            if ($rate->base === $rate->quote || ! in_array($rate->quote, $active, true)) {
                continue;
            }

            $rows[] = [
                'public_id' => (string) str()->ulid(),
                'base_currency' => $rate->base,
                'quote_currency' => $rate->quote,
                'rate' => $rate->rate,
                'source' => $provider->source(),
                'valid_from' => $date->setTime(0, 0),
                'fetched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('loc_exchange_rates')->upsert(
            $rows,
            ['base_currency', 'quote_currency', 'source', 'valid_from'],
            ['rate', 'fetched_at', 'updated_at'],
        );

        return count($rows);
    }
}
