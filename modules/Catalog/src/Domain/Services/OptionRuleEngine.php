<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Services;

use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionError;
use Modules\Catalog\Application\Data\OptionState;
use Modules\Catalog\Application\Data\RuleDefinition;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;

/**
 * Validates a selection against a product's options and rules and computes what the
 * configurator should show (option visibility, required flags, still-allowed values).
 *
 * Rule semantics (data-model §6):
 *  - requires: if the condition holds, the target (option or some of its values) must be selected;
 *  - excludes: if the condition holds, the target is forbidden;
 *  - shows_if: the target is available only while the condition holds.
 * Selections of options hidden by shows_if are ignored while evaluating other conditions
 * (re-evaluated until stable) and reported as errors if the caller submitted them.
 */
final class OptionRuleEngine
{
    private const MAX_PASSES = 6;

    public function __construct(private readonly ConditionEvaluator $conditions) {}

    /**
     * @param  list<OptionDefinition>  $options
     * @param  list<RuleDefinition>  $rules
     * @param  array<string, mixed>  $selections  option code → value code(s) / raw entry
     */
    public function evaluate(array $options, array $rules, array $selections, ?string $locale = null): RuleOutcome
    {
        $locale ??= app()->getLocale();
        $byCode = [];
        foreach ($options as $option) {
            $byCode[$option->code] = $option;
        }

        $submitted = $selections;
        $effective = $selections;
        $restrictions = $this->restrictions($rules, $effective);

        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $dropped = false;
            foreach ($restrictions['hidden_options'] as $code => $_) {
                if (isset($effective[$code])) {
                    unset($effective[$code]);
                    $dropped = true;
                }
            }
            if (! $dropped) {
                break;
            }
            $restrictions = $this->restrictions($rules, $effective);
        }

        $errors = [];
        $states = [];

        foreach ($submitted as $code => $_) {
            if (! isset($byCode[$code])) {
                $errors[] = new OptionError((string) $code, 'unknown_option', __('catalog::errors.unknown_option', ['option' => $code]));
            }
        }

        foreach ($options as $option) {
            $code = $option->code;
            $hiddenBy = $restrictions['hidden_options'][$code] ?? null;
            $excludedBy = $restrictions['excluded_options'][$code] ?? null;
            $visible = $hiddenBy === null && $excludedBy === null;
            $mustHaveAll = $restrictions['required_options'][$code] ?? null;

            $blockedValues = [];
            foreach ($restrictions['hidden_values'][$code] ?? [] as $value => $rule) {
                $blockedValues[$value] = $rule;
            }
            foreach ($restrictions['excluded_values'][$code] ?? [] as $value => $rule) {
                $blockedValues[$value] = $rule;
            }

            $allowed = $option->type->hasValues()
                ? array_values(array_diff($option->valueCodes(), array_keys($blockedValues)))
                : null;

            $required = $visible && ($option->isRequired || $mustHaveAll !== null);
            $states[$code] = new OptionState($visible, $required, $visible ? $allowed : []);

            $selected = $this->selected($submitted[$code] ?? null);

            if (! $visible) {
                if ($selected !== []) {
                    $rule = $hiddenBy ?? $excludedBy;
                    $errors[] = new OptionError($code, $excludedBy !== null ? 'excluded' : 'not_available', $this->message($rule, $locale, 'catalog::errors.option_not_available', ['option' => $option->nameFor($locale)]));
                }

                continue;
            }

            if ($selected === []) {
                if ($required) {
                    $rule = $mustHaveAll;
                    $errors[] = new OptionError($code, 'required', $this->message($rule, $locale, 'catalog::errors.required', ['option' => $option->nameFor($locale)]));
                }

                foreach ($restrictions['required_values'][$code] ?? [] as $values => $rule) {
                    $errors[] = new OptionError($code, 'required_value', $this->message($rule, $locale, 'catalog::errors.required_value', ['option' => $option->nameFor($locale), 'values' => str_replace('|', ', ', (string) $values)]));
                }

                continue;
            }

            array_push($errors, ...$this->validateSelected($option, $selected, $blockedValues, $locale));

            foreach ($restrictions['required_values'][$code] ?? [] as $values => $rule) {
                if (array_intersect($selected, explode('|', (string) $values)) === []) {
                    $errors[] = new OptionError($code, 'required_value', $this->message($rule, $locale, 'catalog::errors.required_value', ['option' => $option->nameFor($locale), 'values' => str_replace('|', ', ', (string) $values)]));
                }
            }
        }

        return new RuleOutcome($errors, $states, $effective);
    }

    /**
     * @param  list<RuleDefinition>  $rules
     * @param  array<string, mixed>  $selections
     * @return array{hidden_options: array<string, RuleDefinition>, excluded_options: array<string, RuleDefinition>, required_options: array<string, RuleDefinition>, hidden_values: array<string, array<string, RuleDefinition>>, excluded_values: array<string, array<string, RuleDefinition>>, required_values: array<string, array<string, RuleDefinition>>}
     */
    private function restrictions(array $rules, array $selections): array
    {
        $r = ['hidden_options' => [], 'excluded_options' => [], 'required_options' => [], 'hidden_values' => [], 'excluded_values' => [], 'required_values' => []];

        foreach ($rules as $rule) {
            $holds = $this->conditions->evaluate($rule->condition, $selections);
            $target = $rule->targetOption;

            switch ($rule->type) {
                case OptionRuleType::ShowsIf:
                    if ($holds) {
                        break;
                    }
                    if ($rule->targetValues === null) {
                        $r['hidden_options'][$target] ??= $rule;
                    } else {
                        foreach ($rule->targetValues as $value) {
                            $r['hidden_values'][$target][$value] ??= $rule;
                        }
                    }
                    break;
                case OptionRuleType::Excludes:
                    if (! $holds) {
                        break;
                    }
                    if ($rule->targetValues === null) {
                        $r['excluded_options'][$target] ??= $rule;
                    } else {
                        foreach ($rule->targetValues as $value) {
                            $r['excluded_values'][$target][$value] ??= $rule;
                        }
                    }
                    break;
                case OptionRuleType::Requires:
                    if (! $holds) {
                        break;
                    }
                    if ($rule->targetValues === null) {
                        $r['required_options'][$target] ??= $rule;
                    } else {
                        $r['required_values'][$target][implode('|', $rule->targetValues)] ??= $rule;
                    }
                    break;
            }
        }

        return $r;
    }

    /**
     * @param  list<string>  $selected
     * @param  array<string, RuleDefinition>  $blocked  value code → blocking rule
     * @return list<OptionError>
     */
    private function validateSelected(OptionDefinition $option, array $selected, array $blocked, string $locale): array
    {
        $errors = [];
        $code = $option->code;
        $name = $option->nameFor($locale);

        if ($option->type->hasValues()) {
            if (! $option->type->isMultiple() && count($selected) > 1) {
                return [new OptionError($code, 'single_value_only', __('catalog::errors.single_value_only', ['option' => $name]))];
            }

            foreach ($selected as $valueCode) {
                if ($option->value($valueCode) === null) {
                    $errors[] = new OptionError($code, 'invalid_value', __('catalog::errors.invalid_value', ['option' => $name, 'value' => $valueCode]));
                } elseif (isset($blocked[$valueCode])) {
                    $errors[] = new OptionError($code, 'value_not_available', $this->message($blocked[$valueCode], $locale, 'catalog::errors.value_not_available', ['option' => $name, 'value' => $option->value($valueCode)->labelFor($locale)]));
                }
            }

            return $errors;
        }

        $entry = $selected[0];
        $config = $option->config;

        return match ($option->type) {
            OptionType::Number => $this->validateNumber($code, $name, $entry, $config),
            OptionType::Text => $this->validateText($code, $name, $entry, $config),
            OptionType::Date => $this->validateDate($code, $name, $entry, $config),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<OptionError>
     */
    private function validateNumber(string $code, string $name, string $entry, array $config): array
    {
        if (! preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', $entry)) {
            return [new OptionError($code, 'not_a_number', __('catalog::errors.not_a_number', ['option' => $name]))];
        }

        $errors = [];
        if (isset($config['min']) && bccomp($entry, (string) $config['min'], 6) < 0) {
            $errors[] = new OptionError($code, 'too_small', __('catalog::errors.too_small', ['option' => $name, 'min' => $config['min']]));
        }
        if (isset($config['max']) && bccomp($entry, (string) $config['max'], 6) > 0) {
            $errors[] = new OptionError($code, 'too_large', __('catalog::errors.too_large', ['option' => $name, 'max' => $config['max']]));
        }
        if (! empty($config['step']) && bccomp(bcmod(bcsub($entry, (string) ($config['min'] ?? 0), 6), (string) $config['step'], 6), '0', 6) !== 0) {
            $errors[] = new OptionError($code, 'bad_step', __('catalog::errors.bad_step', ['option' => $name, 'step' => $config['step']]));
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<OptionError>
     */
    private function validateText(string $code, string $name, string $entry, array $config): array
    {
        $errors = [];
        if (isset($config['max_length']) && mb_strlen($entry) > (int) $config['max_length']) {
            $errors[] = new OptionError($code, 'too_long', __('catalog::errors.too_long', ['option' => $name, 'max' => $config['max_length']]));
        }
        if (! empty($config['regex']) && @preg_match('/'.str_replace('/', '\/', (string) $config['regex']).'/u', $entry) !== 1) {
            $errors[] = new OptionError($code, 'bad_format', __('catalog::errors.bad_format', ['option' => $name]));
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<OptionError>
     */
    private function validateDate(string $code, string $name, string $entry, array $config): array
    {
        try {
            $date = new \DateTimeImmutable($entry);
        } catch (\Exception) {
            return [new OptionError($code, 'bad_date', __('catalog::errors.bad_date', ['option' => $name]))];
        }

        $today = new \DateTimeImmutable('today');
        $errors = [];
        if (isset($config['min_days']) && $date < $today->modify("+{$config['min_days']} days")) {
            $errors[] = new OptionError($code, 'date_too_early', __('catalog::errors.date_too_early', ['option' => $name, 'days' => $config['min_days']]));
        }
        if (isset($config['max_days']) && $date > $today->modify("+{$config['max_days']} days")) {
            $errors[] = new OptionError($code, 'date_too_late', __('catalog::errors.date_too_late', ['option' => $name, 'days' => $config['max_days']]));
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function message(?RuleDefinition $rule, string $locale, string $fallbackKey, array $replace): string
    {
        return $rule?->messageFor($locale) ?? __($fallbackKey, $replace);
    }

    /**
     * @return list<string>
     */
    private function selected(mixed $selection): array
    {
        if ($selection === null || $selection === '' || $selection === []) {
            return [];
        }

        return array_values(array_filter(array_map('strval', (array) $selection), fn (string $v): bool => $v !== ''));
    }
}
