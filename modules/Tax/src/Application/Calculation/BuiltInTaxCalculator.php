<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Tax\Application\Data\AppliedTax;
use Modules\Tax\Application\Data\LineTaxResult;
use Modules\Tax\Application\Data\TaxableDocument;
use Modules\Tax\Application\Data\TaxableLine;
use Modules\Tax\Application\Data\TaxCustomerData;
use Modules\Tax\Application\Data\TaxResult;
use Modules\Tax\Application\Data\TaxSummaryRow;
use Modules\Tax\Domain\Contracts\TaxCalculator;
use Modules\Tax\Domain\Contracts\TaxZoneResolver;
use Modules\Tax\Domain\Enums\RoundingStrategy;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRule;

/**
 * Database-driven calculator (ADR-0006). Pipeline: allocate the document discount -> resolve zones
 * -> rates per line (most specific zone that defines the class) -> rules (reverse charge, exemption,
 * rate override, export zero) -> arithmetic (TaxMath) with per-line or per-document rounding.
 * All amounts are integer minor units; the sum of lines always equals the document totals.
 */
final class BuiltInTaxCalculator implements TaxCalculator
{
    public function __construct(
        private readonly TaxZoneResolver $zones,
        private readonly RuleEvaluator $rules,
        private readonly ExemptionCertificates $certificates,
    ) {}

    public function calculate(TaxableDocument $doc, CommerceContext $ctx): TaxResult
    {
        $lines = $this->collectLines($doc);
        $scale = Money::zero($doc->currency)->scale;
        $bases = $this->lineBases($doc, $lines, $scale);

        $zones = $this->zones->resolve($doc->destination);
        $zoneIds = array_map(fn ($zone): int => $zone->id, $zones);
        $book = RateBook::load($zoneIds, $doc->date);
        $classes = $this->classesFor($lines);
        $rules = TaxRule::query()->applicableAt($doc->date)->get()->all();

        $customer = $this->customerWithContext($doc->customer, $ctx);
        $needsCertificates = collect($rules)->contains(fn (TaxRule $rule): bool => (bool) ($rule->conditions['has_exemption_certificate'] ?? false));
        $ruleContext = new RuleContext(
            customer: $customer,
            sellerCountry: $doc->origin?->countryCode,
            buyerCountry: $doc->destination->countryCode,
            zoneIds: $zoneIds,
            channelId: $ctx->channelId,
            customerGroupId: $customer->customerGroupId,
            certificates: $needsCertificates ? $this->certificates->forCustomer($customer, $doc->date) : [],
        );

        $legalNotes = [];
        $plans = [];

        foreach ($lines as $line) {
            $class = $classes[$line->taxClassCode];
            $rates = $class->kind->isTaxable() ? $book->ratesFor($zones, $class->id) : [];

            if ($class->kind->isTaxable()) {
                foreach ($rules as $rule) {
                    if (! $this->rules->matches($rule, $ruleContext, $class->code)) {
                        continue;
                    }

                    $applied = $this->applyRule($rule, $rates);
                    if ($applied === null) {
                        continue;
                    }

                    $rates = $applied;
                    $note = array_filter($rule->getTranslations('legal_note'), fn (mixed $text): bool => filled($text));
                    if ($note !== [] && ! in_array($note, $legalNotes, true)) {
                        $legalNotes[] = $note;
                    }

                    if ($rule->stop_processing) {
                        break;
                    }
                }
            }

            $plans[$line->key] = ['base' => $bases[$line->key], 'rates' => $rates];
        }

        $strategy = RoundingStrategy::tryFrom((string) config('tax.rounding', 'per_line')) ?? RoundingStrategy::PerLine;
        $results = $strategy === RoundingStrategy::PerDocument
            ? $this->perDocument($doc->priceMode, $plans, $doc->currency, $scale)
            : $this->perLine($doc->priceMode, $plans);

        return $this->assemble($results, $doc->currency, $scale, $legalNotes);
    }

    /**
     * @return list<TaxableLine>
     */
    private function collectLines(TaxableDocument $doc): array
    {
        $lines = $doc->shipping === null ? $doc->lines : [...$doc->lines, $doc->shipping];
        $keys = [];

        foreach ($lines as $line) {
            if (isset($keys[$line->key])) {
                throw new InvalidArgumentException("Duplicate taxable line key [{$line->key}].");
            }
            $keys[$line->key] = true;
        }

        return array_values($lines);
    }

    /**
     * Net/gross base per line after the allocated document discount (shipping is not discounted).
     *
     * @param  list<TaxableLine>  $lines
     * @return array<string, int>
     */
    private function lineBases(TaxableDocument $doc, array $lines, int $scale): array
    {
        $goods = $doc->lines;
        $weights = array_map(fn (TaxableLine $line): int => $line->taxableAmount()->minor, $goods);
        $total = array_sum($weights);
        $discount = $doc->documentDiscount === null ? 0 : min(max($doc->documentDiscount->minor, 0), $total);

        $shares = $discount > 0 && $total > 0
            ? array_map(fn (Money $m): int => $m->minor, Money::ofMinor($discount, $doc->currency, $scale)->allocate($weights))
            : array_fill(0, count($goods), 0);

        $bases = [];
        foreach ($goods as $i => $line) {
            $bases[$line->key] = max($weights[$i] - $shares[$i], 0);
        }

        if ($doc->shipping !== null) {
            $bases[$doc->shipping->key] = $doc->shipping->taxableAmount()->minor;
        }

        return $bases;
    }

    /**
     * @param  list<TaxableLine>  $lines
     * @return array<string, TaxClass>
     */
    private function classesFor(array $lines): array
    {
        $codes = array_values(array_unique(array_map(fn (TaxableLine $line): string => $line->taxClassCode, $lines)));
        $classes = TaxClass::query()->whereIn('code', $codes)->get()->keyBy('code');

        $byCode = [];
        foreach ($codes as $code) {
            $byCode[$code] = $classes->get($code)
                ?? throw new DomainRuleViolation("Unknown tax class [{$code}].", 'unknown-tax-class', 422, ['tax_class' => $code]);
        }

        return $byCode;
    }

    private function customerWithContext(TaxCustomerData $customer, CommerceContext $ctx): TaxCustomerData
    {
        return new TaxCustomerData(
            type: $customer->type,
            taxId: $customer->taxId,
            taxIdStatus: $customer->taxIdStatus,
            customerGroupId: $customer->customerGroupId ?? $ctx->customerGroupId,
            companyId: $customer->companyId ?? $ctx->companyId,
            customerId: $customer->customerId ?? $ctx->customerId,
        );
    }

    /**
     * @param  list<EffectiveRate>  $rates
     * @return list<EffectiveRate>|null null when the rule has nothing to change for this line
     */
    private function applyRule(TaxRule $rule, array $rates): ?array
    {
        $outcome = $this->rules->outcome($rule);

        if ($rule->type->value === 'rate_override') {
            return [new EffectiveRate(
                rateId: null,
                code: 'rule-'.$rule->id,
                name: [app()->getLocale() => $rule->name],
                rate: $outcome->rate,
                listRate: $outcome->rate,
                compound: false,
                ruleId: $rule->id,
                reverseCharge: $outcome->reverseCharge,
            )];
        }

        if (! collect($rates)->contains(fn (EffectiveRate $rate): bool => $rate->chargesTax())) {
            return null;
        }

        return array_map(fn (EffectiveRate $rate): EffectiveRate => $rate->withRule($outcome, $rule->id), $rates);
    }

    /**
     * @param  array<string, array{base: int, rates: list<EffectiveRate>}>  $plans
     * @return array<string, array{net: int, taxes: list<int>, rates: list<EffectiveRate>}>
     */
    private function perLine(TaxMode $mode, array $plans): array
    {
        $results = [];

        foreach ($plans as $key => $plan) {
            $computation = TaxMath::compute($mode, $plan['base'], $plan['rates']);
            $results[$key] = [
                'net' => $computation['net'],
                'taxes' => array_column($computation['parts'], 'tax'),
                'rates' => $plan['rates'],
            ];
        }

        return $results;
    }

    /**
     * Tax is computed once per group of identical rates and allocated back to the lines.
     *
     * @param  array<string, array{base: int, rates: list<EffectiveRate>}>  $plans
     * @return array<string, array{net: int, taxes: list<int>, rates: list<EffectiveRate>}>
     */
    private function perDocument(TaxMode $mode, array $plans, string $currency, int $scale): array
    {
        $groups = [];
        foreach ($plans as $key => $plan) {
            $signature = implode(';', array_map(fn (EffectiveRate $r): string => $r->signature(), $plan['rates']));
            $groups[$signature][] = $key;
        }

        $results = [];

        foreach ($groups as $keys) {
            $rates = $plans[$keys[0]]['rates'];
            $weights = array_map(fn (string $key): int => $plans[$key]['base'], $keys);
            $group = TaxMath::compute($mode, array_sum($weights), $rates);

            $allocated = array_map(fn (array $part): array => $this->allocate($part['tax'], $weights, $currency, $scale), $group['parts']);
            $netShares = $this->allocate($group['net'], $weights, $currency, $scale);
            $preserved = TaxMath::grossIsPreserved($rates);

            foreach ($keys as $i => $key) {
                $taxes = array_map(fn (array $shares): int => $shares[$i], $allocated);
                $base = $plans[$key]['base'];

                $net = match (true) {
                    $mode === TaxMode::Exclusive => $base,
                    $preserved => $base - array_sum($taxes),
                    default => $netShares[$i],
                };

                $results[$key] = ['net' => $net, 'taxes' => $taxes, 'rates' => $rates];
            }
        }

        $ordered = [];
        foreach (array_keys($plans) as $key) {
            $ordered[$key] = $results[$key];
        }

        return $ordered;
    }

    /**
     * @param  list<int>  $weights
     * @return list<int>
     */
    private function allocate(int $amount, array $weights, string $currency, int $scale): array
    {
        if ($amount === 0 || array_sum($weights) === 0) {
            return array_fill(0, count($weights), 0);
        }

        return array_map(fn (Money $m): int => $m->minor, Money::ofMinor($amount, $currency, $scale)->allocate($weights));
    }

    /**
     * @param  array<string, array{net: int, taxes: list<int>, rates: list<EffectiveRate>}>  $results
     * @param  list<array<string, string>>  $legalNotes
     */
    private function assemble(array $results, string $currency, int $scale, array $legalNotes): TaxResult
    {
        $money = fn (int $minor): Money => Money::ofMinor($minor, $currency, $scale);

        $lines = [];
        $summary = [];
        $netTotal = $taxTotal = 0;
        $reverseCharge = false;

        foreach ($results as $key => $result) {
            $applied = [];
            $previousTax = 0;

            foreach ($result['rates'] as $i => $rate) {
                $tax = $result['taxes'][$i] ?? 0;
                $base = $rate->compound ? $result['net'] + $previousTax : $result['net'];
                $previousTax += $tax;
                $reverseCharge = $reverseCharge || $rate->reverseCharge;

                $applied[] = new AppliedTax($rate->rateId, $rate->code, $rate->name, $this->rateString($rate->rate), $rate->compound, $money($base), $money($tax), $rate->ruleId, $rate->reverseCharge);

                $groupKey = implode('|', [$rate->rateId ?? $rate->code, $rate->rate, $rate->ruleId ?? 0, (int) $rate->reverseCharge]);
                $row = $summary[$groupKey] ?? ['rate' => $rate, 'base' => 0, 'tax' => 0];
                $row['base'] += $base;
                $row['tax'] += $tax;
                $summary[$groupKey] = $row;
            }

            $tax = array_sum($result['taxes']);
            $netTotal += $result['net'];
            $taxTotal += $tax;
            $lines[$key] = new LineTaxResult($money($result['net']), $money($tax), $money($result['net'] + $tax), $applied);
        }

        $rows = array_values(array_map(
            fn (array $row): TaxSummaryRow => new TaxSummaryRow($row['rate']->rateId, $row['rate']->code, $row['rate']->name, $this->rateString($row['rate']->rate), $money($row['base']), $money($row['tax']), $row['rate']->reverseCharge),
            $summary,
        ));

        return new TaxResult($money($taxTotal), $money($netTotal), $money($netTotal + $taxTotal), $lines, $rows, $legalNotes, $reverseCharge);
    }

    private function rateString(string $rate): string
    {
        return (string) BigDecimal::of($rate)->toScale(4, RoundingMode::HalfUp);
    }
}
