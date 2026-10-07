<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Money;

use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Currency as BrickCurrency;
use Brick\Money\Money as BrickMoney;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Money value object: integer amount in minor units + ISO 4217 currency.
 * Never use floats for money. Cross-currency arithmetic is forbidden;
 * convert explicitly via a CurrencyConverter contract (Localization module).
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(
        public int $minor,
        public string $currency,
        public int $scale,
    ) {}

    public static function ofMinor(int $minor, string $currency, ?int $scale = null): self
    {
        $currency = strtoupper($currency);

        return new self($minor, $currency, $scale ?? self::defaultScale($currency));
    }

    /**
     * From a decimal string/int ("19.99"). Rounds HALF_UP to the currency scale.
     */
    public static function of(string|int $amount, string $currency, ?int $scale = null): self
    {
        $currency = strtoupper($currency);
        $scale ??= self::defaultScale($currency);
        $brick = BrickMoney::of($amount, self::brickCurrency($currency, $scale), roundingMode: RoundingMode::HalfUp);

        return new self($brick->getMinorAmount()->toInt(), $currency, $scale);
    }

    public static function zero(string $currency, ?int $scale = null): self
    {
        return self::ofMinor(0, $currency, $scale);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency, $this->scale);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency, $this->scale);
    }

    public function multipliedBy(string|int $multiplier, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        $result = $this->toBrick()->multipliedBy($multiplier, $rounding);

        return new self($result->getMinorAmount()->toInt(), $this->currency, $this->scale);
    }

    /**
     * Percentage of this amount, e.g. percentage('20') for 20 %.
     */
    public function percentage(string|int $percent, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        $result = $this->toBrick()->multipliedBy($percent, $rounding)->dividedBy(100, $rounding);

        return new self($result->getMinorAmount()->toInt(), $this->currency, $this->scale);
    }

    /**
     * Split into parts by ratios without losing a single minor unit.
     *
     * @param  list<int>  $ratios
     * @return list<self>
     */
    public function allocate(array $ratios): array
    {
        return array_map(
            fn (BrickMoney $m): self => new self($m->getMinorAmount()->toInt(), $this->currency, $this->scale),
            $this->toBrick()->allocate($ratios, AllocationMode::FloorToLargestRemainder),
        );
    }

    public function negated(): self
    {
        return new self(-$this->minor, $this->currency, $this->scale);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->scale === $other->scale && $this->minor === $other->minor;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    /**
     * Decimal string representation, e.g. "19.99".
     */
    public function decimal(): string
    {
        return (string) $this->toBrick()->getAmount();
    }

    public function format(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->toBrick()->formatToLocale($locale);
    }

    public function toBrick(): BrickMoney
    {
        return BrickMoney::ofMinor($this->minor, self::brickCurrency($this->currency, $this->scale));
    }

    /**
     * API shape (ADR-0003): amount in minor units as a string (safe for JS > 2^53).
     *
     * @return array{amount: string, currency: string, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'amount' => (string) $this->minor,
            'currency' => $this->currency,
            'formatted' => $this->format(),
        ];
    }

    public function __toString(): string
    {
        return $this->decimal().' '.$this->currency;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Currency mismatch: {$this->currency} vs {$other->currency}. Convert explicitly.");
        }

        if ($this->scale !== $other->scale) {
            throw new InvalidArgumentException("Scale mismatch for {$this->currency}: {$this->scale} vs {$other->scale}.");
        }
    }

    private static function defaultScale(string $currency): int
    {
        try {
            return BrickCurrency::of($currency)->getDefaultFractionDigits();
        } catch (\Throwable) {
            return 2;
        }
    }

    private static function brickCurrency(string $currency, int $scale): BrickCurrency
    {
        try {
            $iso = BrickCurrency::of($currency);
            if ($iso->getDefaultFractionDigits() === $scale) {
                return $iso;
            }
        } catch (\Throwable) {
            // custom currency (e.g. loyalty points) — fall through
        }

        return new BrickCurrency($currency, 0, $currency, $scale);
    }
}
