<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Components;

use Closure;
use Filament\Forms\Components\TextInput;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;

/**
 * Edits a "<name>_amount" minor-units column in major units ("1999.90").
 * The currency is shown as a suffix; it comes from a fixed code or a closure
 * (e.g. the document's / price list's currency).
 *
 *   MoneyInput::make('unit_price_amount')->currency(fn (Get $get) => $get('currency'))
 */
class MoneyInput extends TextInput
{
    protected string|Closure|null $currency = null;

    protected bool $allowNegative = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inputMode('decimal');
        $this->rule('regex:/^-?\d{1,15}([.,]\d{0,4})?$/');
        $this->suffix(fn (): string => $this->getCurrency());

        $this->formatStateUsing(fn (mixed $state): ?string => $state === null || $state === ''
            ? null
            : Money::ofMinor((int) $state, $this->getCurrency(), $this->decimals())->decimal());

        $this->dehydrateStateUsing(fn (mixed $state): ?int => $state === null || $state === ''
            ? null
            : Money::of(str_replace([',', ' '], ['.', ''], (string) $state), $this->getCurrency(), $this->decimals())->minor);

        $this->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if (! $this->allowNegative && is_string($value) && str_starts_with(trim($value), '-')) {
                $fail(__('validation.min.numeric', ['attribute' => $this->getLabel(), 'min' => 0]));
            }
        });
    }

    public function currency(string|Closure|null $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function allowNegative(bool $condition = true): static
    {
        $this->allowNegative = $condition;

        return $this;
    }

    public function getCurrency(): string
    {
        return (string) ($this->evaluate($this->currency) ?: app(CurrencyProvider::class)->base());
    }

    private function decimals(): int
    {
        return app(CurrencyProvider::class)->decimals($this->getCurrency());
    }
}
