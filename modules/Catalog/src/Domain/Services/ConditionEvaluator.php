<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Services;

use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;

/**
 * Evaluates the OptionRule condition grammar against a selection:
 *
 *   {"all": [ {"option": "material", "in": ["metal"]},
 *             {"any": [ {"option": "size", "not_in": ["xs"]}, {"option": "text", "filled": true} ]} ]}
 *
 * Leaf operators: in, not_in, filled, empty, gt, gte, lt, lte (numeric). Composite: all, any, not.
 * A selection maps option code → value code(s) / raw entry; null, '' and [] count as "not selected".
 */
final class ConditionEvaluator
{
    private const LEAF_OPERATORS = ['in', 'not_in', 'filled', 'empty', 'gt', 'gte', 'lt', 'lte'];

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $selections
     */
    public function evaluate(array $node, array $selections): bool
    {
        if (array_key_exists('all', $node)) {
            foreach ($this->children($node['all']) as $child) {
                if (! $this->evaluate($child, $selections)) {
                    return false;
                }
            }

            return true;
        }

        if (array_key_exists('any', $node)) {
            foreach ($this->children($node['any']) as $child) {
                if ($this->evaluate($child, $selections)) {
                    return true;
                }
            }

            return false;
        }

        if (array_key_exists('not', $node)) {
            return ! $this->evaluate((array) $node['not'], $selections);
        }

        return $this->leaf($node, $selections);
    }

    /**
     * Option codes a condition depends on (for validation and variant planning).
     *
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    public function referencedOptions(array $node): array
    {
        $codes = [];

        foreach (['all', 'any'] as $key) {
            foreach ($this->children($node[$key] ?? []) as $child) {
                $codes = [...$codes, ...$this->referencedOptions($child)];
            }
        }

        if (isset($node['not'])) {
            $codes = [...$codes, ...$this->referencedOptions((array) $node['not'])];
        }

        if (isset($node['option'])) {
            $codes[] = (string) $node['option'];
        }

        return array_values(array_unique($codes));
    }

    /**
     * Throws when a condition cannot be evaluated; used when saving rules.
     *
     * @param  array<string, mixed>  $node
     */
    public function assertValid(array $node): void
    {
        if ($node === []) {
            return;
        }

        foreach (['all', 'any'] as $key) {
            if (array_key_exists($key, $node)) {
                foreach ($this->children($node[$key]) as $child) {
                    $this->assertValid($child);
                }

                return;
            }
        }

        if (array_key_exists('not', $node)) {
            $this->assertValid((array) $node['not']);

            return;
        }

        if (! isset($node['option']) || ! is_string($node['option']) || $node['option'] === '') {
            throw CatalogRuleViolation::invalidCondition('leaf without "option"');
        }

        $operators = array_values(array_intersect(array_keys($node), self::LEAF_OPERATORS));
        if (count($operators) !== 1) {
            throw CatalogRuleViolation::invalidCondition("option [{$node['option']}] needs exactly one operator");
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $selections
     */
    private function leaf(array $node, array $selections): bool
    {
        $option = (string) ($node['option'] ?? throw CatalogRuleViolation::invalidCondition('leaf without "option"'));
        $values = $this->values($selections[$option] ?? null);

        foreach (self::LEAF_OPERATORS as $operator) {
            if (! array_key_exists($operator, $node)) {
                continue;
            }

            $operand = $node[$operator];

            return match ($operator) {
                'in' => array_intersect($values, array_map('strval', (array) $operand)) !== [],
                'not_in' => array_intersect($values, array_map('strval', (array) $operand)) === [],
                'filled' => ($values !== []) === (bool) $operand,
                'empty' => ($values === []) === (bool) $operand,
                default => $this->compare($operator, $values, $operand),
            };
        }

        throw CatalogRuleViolation::invalidCondition("option [{$option}] has no operator");
    }

    /**
     * @param  list<string>  $values
     */
    private function compare(string $operator, array $values, mixed $operand): bool
    {
        $actual = $values[0] ?? null;

        $plain = fn (mixed $v): bool => is_scalar($v) && (bool) preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', (string) $v);

        if ($actual === null || ! $plain($actual) || ! $plain($operand)) {
            return false;
        }

        return match ($operator) {
            'gt' => bccomp((string) $actual, (string) $operand, 6) > 0,
            'gte' => bccomp((string) $actual, (string) $operand, 6) >= 0,
            'lt' => bccomp((string) $actual, (string) $operand, 6) < 0,
            'lte' => bccomp((string) $actual, (string) $operand, 6) <= 0,
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    private function values(mixed $selection): array
    {
        if ($selection === null || $selection === '' || $selection === []) {
            return [];
        }

        return array_values(array_filter(array_map('strval', (array) $selection), fn (string $v): bool => $v !== ''));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function children(mixed $children): array
    {
        return array_values(array_filter((array) $children, 'is_array'));
    }
}
