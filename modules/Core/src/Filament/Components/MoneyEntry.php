<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Components;

use Closure;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Money\Money;

/**
 * Infolist counterpart of MoneyColumn.
 */
class MoneyEntry extends TextEntry
{
    protected string|Closure $currencyColumn = 'currency';

    protected function setUp(): void
    {
        parent::setUp();

        $this->state(fn (Model $record): ?Money => MoneyColumn::resolveMoney($record, $this->getName(), (string) $this->evaluate($this->currencyColumn)));
        $this->formatStateUsing(fn (?Money $state): string => $state?->format() ?? '—');
    }

    public function currencyColumn(string|Closure $column): static
    {
        $this->currencyColumn = $column;

        return $this;
    }
}
