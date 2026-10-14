<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Services;

use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionValueDefinition;
use Modules\Catalog\Application\Data\PlannedVariant;
use Modules\Catalog\Application\Data\RuleDefinition;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;

/**
 * Cartesian product of the variant-defining options minus combinations that the rules forbid.
 * Only rules that reference variant options exclusively take part (rules about free-form or
 * non-variant options cannot be decided at generation time).
 */
final class CombinationPlanner
{
    public const DEFAULT_LIMIT = 1000;

    public function __construct(
        private readonly OptionRuleEngine $engine,
        private readonly ConditionEvaluator $conditions,
    ) {}

    /**
     * @param  list<OptionDefinition>  $variantOptions  options with predefined values, in display order
     * @param  list<RuleDefinition>  $rules
     * @return list<PlannedVariant> statuses New or Excluded (existing variants are marked by the caller)
     */
    public function plan(array $variantOptions, array $rules, int $limit = self::DEFAULT_LIMIT, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $total = 1;
        foreach ($variantOptions as $option) {
            $total *= max(1, count($option->values));
            if ($total > $limit) {
                throw CatalogRuleViolation::tooManyCombinations($total, $limit);
            }
        }

        if ($variantOptions === [] || array_filter($variantOptions, fn (OptionDefinition $o): bool => $o->values === []) !== []) {
            return [];
        }

        if ($total > $limit) {
            throw CatalogRuleViolation::tooManyCombinations($total, $limit);
        }

        $codes = array_map(fn (OptionDefinition $o): string => $o->code, $variantOptions);
        $applicable = array_values(array_filter($rules, function (RuleDefinition $rule) use ($codes): bool {
            return in_array($rule->targetOption, $codes, true)
                && array_diff($this->conditions->referencedOptions($rule->condition), $codes) === [];
        }));

        $plans = [];
        foreach ($this->product($variantOptions) as $combination) {
            $valueIds = [];
            $valueCodes = [];
            $labels = [];
            foreach ($combination as $optionCode => $value) {
                $valueIds[$optionCode] = $value->id;
                $valueCodes[$optionCode] = $value->code;
                $labels[] = $value->labelFor($locale);
            }

            $outcome = $this->engine->evaluate($variantOptions, $applicable, $valueCodes, $locale);
            $plans[] = new PlannedVariant(
                valueIds: $valueIds,
                valueCodes: $valueCodes,
                hash: CombinationHash::of(array_values($valueIds)),
                label: implode(' · ', $labels),
                status: $outcome->isValid() ? VariantPlanStatus::New : VariantPlanStatus::Excluded,
                reason: $outcome->errors[0]->message ?? null,
            );
        }

        return $plans;
    }

    /**
     * @param  list<OptionDefinition>  $options
     * @return \Generator<int, array<string, OptionValueDefinition>>
     */
    private function product(array $options): \Generator
    {
        $indexes = array_fill(0, count($options), 0);
        $sizes = array_map(fn (OptionDefinition $o): int => count($o->values), $options);

        while (true) {
            $combination = [];
            foreach ($options as $i => $option) {
                $combination[$option->code] = $option->values[$indexes[$i]];
            }
            yield $combination;

            for ($i = count($options) - 1; $i >= 0; $i--) {
                if (++$indexes[$i] < $sizes[$i]) {
                    continue 2;
                }
                $indexes[$i] = 0;
            }

            return;
        }
    }
}
