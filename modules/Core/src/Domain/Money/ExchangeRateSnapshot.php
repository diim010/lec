<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use JsonSerializable;

/**
 * Immutable record of the rate used for a conversion (ADR-0004). Documents store it so
 * that base-currency amounts are reproducible and never recalculated retroactively.
 * 1 {base} = {rate} {quote}.
 */
final readonly class ExchangeRateSnapshot implements JsonSerializable
{
    public function __construct(
        public string $base,
        public string $quote,
        public string $rate,
        public string $source,
        public DateTimeImmutable $validFrom,
    ) {}

    public static function identity(string $currency): self
    {
        return new self($currency, $currency, '1', 'identity', new DateTimeImmutable('@0'));
    }

    public function inverse(): self
    {
        $inverse = BigDecimal::one()->dividedBy($this->rate, 12, RoundingMode::HalfUp);

        return new self($this->quote, $this->base, (string) $inverse->strippedOfTrailingZeros(), $this->source, $this->validFrom);
    }

    /**
     * @param  array{base: string, quote: string, rate: string, source: string, valid_from: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['base'], $data['quote'], $data['rate'], $data['source'], new DateTimeImmutable($data['valid_from']));
    }

    /**
     * @return array{base: string, quote: string, rate: string, source: string, valid_from: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'base' => $this->base,
            'quote' => $this->quote,
            'rate' => $this->rate,
            'source' => $this->source,
            'valid_from' => $this->validFrom->format(DATE_ATOM),
        ];
    }
}
