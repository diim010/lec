<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;

/**
 * Maps a Money attribute onto two columns (ADR-0003): "<attr>_amount" (bigint minor
 * units) and a currency column — the document's shared "currency" or "<attr>_currency".
 *
 *   'total' => MoneyCast::class.':currency'          // total_amount + currency
 *   'price' => MoneyCast::class.':price_currency'    // price_amount + price_currency
 *
 * @implements CastsAttributes<Money|null, Money|null>
 */
final class MoneyCast implements CastsAttributes
{
    public function __construct(private readonly string $currencyColumn = 'currency') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        $minor = $attributes[$key.'_amount'] ?? null;
        $currency = $attributes[$this->currencyColumn] ?? null;

        return $minor === null || $currency === null
            ? null
            : Money::ofMinor((int) $minor, (string) $currency, app(CurrencyProvider::class)->decimals((string) $currency));
    }

    /**
     * @return array<string, mixed>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key.'_amount' => null];
        }

        if (! $value instanceof Money) {
            throw new InvalidArgumentException("Attribute [{$key}] expects a Money instance.");
        }

        $existing = $attributes[$this->currencyColumn] ?? null;
        if ($existing !== null && $existing !== $value->currency && $this->currencyColumn !== $key.'_currency') {
            throw new InvalidArgumentException("Attribute [{$key}] currency {$value->currency} differs from document currency {$existing}.");
        }

        return [$key.'_amount' => $value->minor, $this->currencyColumn => $value->currency];
    }
}
