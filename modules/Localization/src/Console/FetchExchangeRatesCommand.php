<?php

declare(strict_types=1);

namespace Modules\Localization\Console;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Modules\Localization\Application\Actions\FetchExchangeRates;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;

final class FetchExchangeRatesCommand extends Command
{
    protected $signature = 'rates:fetch {source=cbr : cbr|ecb} {--date= : Y-m-d, default today}';

    protected $description = 'Fetch exchange rates from a provider for active currencies';

    public function handle(): int
    {
        $provider = collect(app()->tagged('localization.rate_providers'))
            ->first(fn (ExchangeRateProvider $p): bool => $p->source() === $this->argument('source'));

        if ($provider === null) {
            $this->error('Unknown source.');

            return self::FAILURE;
        }

        $count = FetchExchangeRates::make()->handle($provider, $this->option('date') ? new DateTimeImmutable((string) $this->option('date')) : null);
        $this->info("Stored {$count} rates from {$provider->source()}.");

        return self::SUCCESS;
    }
}
