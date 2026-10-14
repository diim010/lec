<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Data;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Domain\Contracts\PriceDataSource;

/**
 * Mutable state passed through the pipeline stages for ONE line.
 *
 * Amounts live in the *working currency* (currency of the list whose rows produced the base price)
 * until CurrencyFallbackStage converts them to the context currency; option modifiers that are
 * already in the context currency wait in $deferred and are added after the conversion.
 */
final class PriceCalculation
{
    /** List whose rows produced the base price (the selected list, a parent or the conversion source). */
    public ?PriceListData $sourceList = null;

    public ?Money $unit = null;

    public ?Money $compareAt = null;

    /** Unit price before price rules (tiers and option modifiers included). */
    public ?Money $original = null;

    /** @var list<AppliedPriceRule> */
    public array $appliedRules = [];

    /** @var list<Money> */
    public array $deferred = [];

    public bool $converted = false;

    public ?ExchangeRateSnapshot $rate = null;

    /** @var list<array{stage: string, unit: ?string, note: ?string}> */
    public array $trace = [];

    public function __construct(
        public readonly PriceRequest $request,
        public readonly CommerceContext $context,
        public readonly PriceListData $list,
        public readonly PriceDataSource $data,
        public readonly bool $tracing = false,
    ) {}

    public function targetCurrency(): string
    {
        return $this->context->currency;
    }

    public function hasPrice(): bool
    {
        return $this->unit !== null;
    }

    public function record(string $stage, ?string $note = null): void
    {
        if ($this->tracing) {
            $this->trace[] = ['stage' => $stage, 'unit' => $this->unit?->__toString(), 'note' => $note];
        }
    }
}
