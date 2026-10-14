<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeInterface;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Localization\Domain\Models\ExchangeRate;

final class EloquentExchangeRateRepository implements ExchangeRateRepository
{
    public function __construct(private readonly CurrencyProvider $currencies) {}

    public function rateAt(string $from, string $to, ?DateTimeInterface $at = null): ExchangeRateSnapshot
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        $at ??= new DateTimeImmutable;

        if ($from === $to) {
            return ExchangeRateSnapshot::identity($from);
        }

        if (($direct = $this->latest($from, $to, $at)) !== null) {
            return $direct->toSnapshot();
        }

        if (($inverse = $this->latest($to, $from, $at)) !== null) {
            return $inverse->toSnapshot()->inverse();
        }

        // Cross rate through the base currency: from→base→to.
        $base = $this->currencies->base();
        if ($from !== $base && $to !== $base) {
            try {
                $leg1 = $this->rateAt($from, $base, $at);
                $leg2 = $this->rateAt($base, $to, $at);
            } catch (ExchangeRateNotFound) {
                throw ExchangeRateNotFound::for($from, $to, $at);
            }

            $rate = BigDecimal::of($leg1->rate)->multipliedBy($leg2->rate)->toScale(8, RoundingMode::HalfUp)->strippedOfTrailingZeros();
            $validFrom = max($leg1->validFrom, $leg2->validFrom);

            return new ExchangeRateSnapshot($from, $to, (string) $rate, "cross:{$leg1->source}+{$leg2->source}", $validFrom);
        }

        throw ExchangeRateNotFound::for($from, $to, $at);
    }

    private function latest(string $base, string $quote, DateTimeInterface $at): ?ExchangeRate
    {
        return ExchangeRate::query()
            ->where('base_currency', $base)
            ->where('quote_currency', $quote)
            ->where('valid_from', '<=', $at)
            ->orderByDesc('valid_from')
            // manual rates win over feeds for the same moment
            ->orderByRaw("CASE WHEN source = 'manual' THEN 0 ELSE 1 END")
            ->first();
    }
}
