<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation\Stages;

use Brick\Math\BigDecimal;
use Closure;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Pricing\Application\Calculation\Quantity;
use Modules\Pricing\Application\Calculation\RuleMatcher;
use Modules\Pricing\Application\Data\AppliedPriceRule;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Application\Data\PriceRuleData;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;

/**
 * Applies matching price rules in priority order to the running unit price; a rule with
 * stop_processing ends the chain. Records the price before rules as the "original" price.
 */
final class PriceRulesStage implements PriceCalculationStage
{
    public function __construct(private readonly CurrencyProvider $currencies) {}

    public function priority(): int
    {
        return 40;
    }

    public function handle(PriceCalculation $calculation, Closure $next): PriceCalculation
    {
        if (! $calculation->hasPrice()) {
            return $next($calculation);
        }

        $calculation->original = $calculation->unit;

        foreach ($calculation->data->rules() as $rule) {
            if (! RuleMatcher::matches($rule, $calculation)) {
                continue;
            }

            $before = $calculation->unit;
            $after = $this->apply($rule, $calculation, $before);

            if ($after === null) {
                $calculation->record('rule', "{$rule->name}: skipped (no amount for {$before->currency})");

                continue;
            }

            $after = $after->isNegative() ? Money::zero($after->currency, $after->scale) : $after;

            if (! $after->equals($before)) {
                $type = (string) ($rule->action['type'] ?? '');
                $calculation->appliedRules[] = new AppliedPriceRule($rule->id, $rule->publicId, $rule->name, $type, $after->minus($before));
                $calculation->unit = $after;
            }

            $calculation->record('rule', $rule->name);

            if ($rule->stopProcessing) {
                break;
            }
        }

        return $next($calculation);
    }

    private function apply(PriceRuleData $rule, PriceCalculation $calculation, Money $unit): ?Money
    {
        $action = $rule->action;

        return match (PriceRuleActionType::tryFrom((string) ($action['type'] ?? ''))) {
            PriceRuleActionType::PercentOff => $this->percentOff($unit, $action['value'] ?? null),
            PriceRuleActionType::FixedOff => ($amount = $this->amount($action, $calculation, $unit)) === null ? null : $unit->minus($amount),
            PriceRuleActionType::FixedPrice => $this->amount($action, $calculation, $unit),
            PriceRuleActionType::TierTable => $this->tierTable($unit, $action, $calculation->request->quantity),
            null => $unit,
        };
    }

    private function percentOff(Money $unit, mixed $value): Money
    {
        if (! is_numeric($value)) {
            return $unit;
        }

        $percent = BigDecimal::min(BigDecimal::max(BigDecimal::of((string) $value), 0), 100);

        return $unit->minus($unit->percentage((string) $percent));
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function tierTable(Money $unit, array $action, string $quantity): Money
    {
        $percent = null;
        $best = null;

        foreach ((array) ($action['tiers'] ?? []) as $tier) {
            $min = $tier['min_qty'] ?? null;
            if (! is_numeric($min) || ! is_numeric($tier['percent'] ?? null) || ! Quantity::atLeast($quantity, (string) $min)) {
                continue;
            }

            if ($best === null || bccomp((string) $min, $best, 4) > 0) {
                $best = (string) $min;
                $percent = $tier['percent'];
            }
        }

        return $percent === null ? $unit : $this->percentOff($unit, $percent);
    }

    /**
     * Fixed amount of the action in the working currency: explicit value for that currency, else the
     * base-currency value converted at the current rate; null when neither exists.
     *
     * @param  array<string, mixed>  $action
     */
    private function amount(array $action, PriceCalculation $calculation, Money $unit): ?Money
    {
        $amounts = (array) ($action['amounts'] ?? []);

        if (isset($amounts[$unit->currency]) && is_numeric($amounts[$unit->currency])) {
            return Money::ofMinor((int) $amounts[$unit->currency], $unit->currency, $unit->scale);
        }

        $base = $this->currencies->base();
        if ($base === $unit->currency || ! isset($amounts[$base]) || ! is_numeric($amounts[$base])) {
            return null;
        }

        try {
            $rate = $calculation->data->rate($base, $unit->currency);
        } catch (ExchangeRateNotFound) {
            return null;
        }

        return $calculation->data->convert(Money::ofMinor((int) $amounts[$base], $base, $this->currencies->decimals($base)), $rate);
    }
}
