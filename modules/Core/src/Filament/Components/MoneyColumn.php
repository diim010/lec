<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Components;

use Closure;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;

/**
 * Displays a "<name>_amount" + currency pair in the document currency (ADR-0003).
 *
 *   MoneyColumn::make('total')                       // total_amount + currency
 *   MoneyColumn::make('price')->currencyColumn('price_currency')
 *   MoneyColumn::make('total')->baseAmountColumn('base_total_amount') // tooltip in base currency
 */
class MoneyColumn extends TextColumn
{
    protected string|Closure $currencyColumn = 'currency';

    protected ?string $baseAmountColumn = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alignEnd();
        $this->fontFamily(FontFamily::Mono);

        $this->state(fn (Model $record): ?Money => self::resolveMoney($record, $this->getName(), $this->evaluate($this->currencyColumn)));
        $this->formatStateUsing(fn (?Money $state): string => $state?->format() ?? '—');
        $this->sortable([$this->getName().'_amount']);

        $this->tooltip(function (Model $record): ?string {
            if ($this->baseAmountColumn === null) {
                return null;
            }
            $base = app(CurrencyProvider::class)->base();
            $currency = $record->getAttribute((string) $this->evaluate($this->currencyColumn));
            $amount = $record->getAttribute($this->baseAmountColumn);

            return $currency === $base || $amount === null ? null : '≈ '.Money::ofMinor((int) $amount, $base)->format();
        });
    }

    public function currencyColumn(string|Closure $column): static
    {
        $this->currencyColumn = $column;

        return $this;
    }

    public function baseAmountColumn(?string $column): static
    {
        $this->baseAmountColumn = $column;

        return $this;
    }

    public static function resolveMoney(Model $record, string $name, string $currencyColumn): ?Money
    {
        $amount = $record->getAttribute($name.'_amount');
        $currency = $record->getAttribute($currencyColumn);

        if ($amount === null || $currency === null) {
            return null;
        }

        return Money::ofMinor((int) $amount, (string) $currency, app(CurrencyProvider::class)->decimals((string) $currency));
    }
}
