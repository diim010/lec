<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Illuminate\Support\Str;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Actions\SyncProductOptions;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Models\OptionRule;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductOption;
use Modules\Catalog\Domain\Models\ProductOptionValue;

/**
 * Translates between the product edit form (options repeater + rules builder) and the domain:
 * model → form state on load, form state → SyncProductOptions / SaveOptionRule on save.
 * Rules whose condition the builder cannot express (nested groups, "not") are left untouched.
 */
final class ProductOptionsState
{
    private const LEAF_OPERATORS = ['in', 'not_in', 'filled', 'empty', 'gt', 'gte', 'lt', 'lte'];

    /**
     * @return array{product_options: list<array<string, mixed>>, option_rules: array<string, array<string, mixed>>, hidden_rules: int}
     */
    public static function fill(Product $product): array
    {
        $product->loadMissing(['productOptions.option.values', 'productOptions.allowedValues', 'optionRules']);
        $base = CatalogLookups::baseCurrency();

        $rows = $product->productOptions->map(function (ProductOption $po) use ($base): array {
            $allowed = $po->allowedValues;
            $allValueIds = $po->option->values->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return [
                'option_id' => $po->option_id,
                'is_required' => $po->is_required,
                'affects_variant' => $po->affects_variant,
                'allowed_values' => $allowed->isEmpty() ? $allValueIds : $allowed->pluck('option_value_id')->map(fn ($id): int => (int) $id)->all(),
                'default_value' => $allowed->firstWhere('is_default', true)?->option_value_id,
                'value_prices' => $allowed
                    ->filter(fn (ProductOptionValue $v): bool => $v->price_modifier_type !== null)
                    ->map(fn (ProductOptionValue $v): array => [
                        'option_value_id' => $v->option_value_id,
                        'type' => $v->price_modifier_type?->value,
                        'amount' => $v->price_modifier_amounts[$base] ?? null,
                        'percent' => $v->price_modifier_percent === null ? null : rtrim(rtrim((string) $v->price_modifier_percent, '0'), '.'),
                    ])->values()->all(),
            ];
        })->values()->all();

        $items = [];
        $hidden = 0;
        foreach ($product->optionRules as $rule) {
            $decoded = self::decode($rule);
            if ($decoded === null) {
                $hidden++;

                continue;
            }
            $items[(string) Str::uuid()] = ['type' => $rule->type->value, 'data' => $decoded];
        }

        return ['product_options' => $rows, 'option_rules' => $items, 'hidden_rules' => $hidden];
    }

    /**
     * Persists the options repeater and the rules builder through the domain actions.
     *
     * @param  array<string, mixed>  $data  form state (already dehydrated)
     */
    public static function persist(Product $product, array $data): void
    {
        if (! $product->type->supportsOptions() || ! array_key_exists('product_options', $data)) {
            return;
        }

        SyncProductOptions::make()->handle($product, self::syncRows((array) $data['product_options']));

        self::persistRules($product->refresh(), array_values((array) ($data['option_rules'] ?? [])));
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function syncRows(array $rows): array
    {
        $base = CatalogLookups::baseCurrency();
        $result = [];

        foreach (array_values($rows) as $row) {
            $option = CatalogLookups::option($row['option_id'] ?? null);
            if ($option === null) {
                continue;
            }

            $entry = ['option_id' => $option->id, 'is_required' => (bool) ($row['is_required'] ?? true), 'affects_variant' => (bool) ($row['affects_variant'] ?? true), 'values' => []];

            if ($option->type->hasValues()) {
                $allIds = $option->values->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
                $allowed = collect((array) ($row['allowed_values'] ?? []))->map(fn ($id): int => (int) $id)->unique()->values();
                $prices = collect((array) ($row['value_prices'] ?? []))->filter(fn ($p): bool => filled($p['option_value_id'] ?? null))->keyBy(fn ($p): int => (int) $p['option_value_id']);
                $default = filled($row['default_value'] ?? null) ? (int) $row['default_value'] : null;

                $inherits = $allowed->isEmpty() || ($allowed->sort()->values()->all() === $allIds && $prices->isEmpty() && $default === null);

                if (! $inherits) {
                    $entry['values'] = $allowed->map(function (int $id) use ($prices, $default, $base): array {
                        $price = $prices->get($id);
                        $type = CatalogLookups::scalar($price['type'] ?? null);

                        return [
                            'option_value_id' => $id,
                            'is_default' => $default === $id,
                            'price_modifier_type' => $type,
                            'price_modifier_percent' => $type === 'percent' && filled($price['percent'] ?? null) ? (string) $price['percent'] : null,
                            'price_modifier_amounts' => $type === 'fixed' && filled($price['amount'] ?? null) ? [$base => (string) (int) $price['amount']] : null,
                        ];
                    })->all();
                }
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function persistRules(Product $product, array $items): void
    {
        $existing = $product->optionRules()->get()->keyBy('public_id');
        $kept = [];

        foreach ($items as $position => $item) {
            $data = (array) ($item['data'] ?? []);
            $rule = filled($data['rule_id'] ?? null) ? $existing->get($data['rule_id']) : null;

            $saved = SaveOptionRule::make()->handle($product, [
                'type' => OptionRuleType::from((string) $item['type']),
                'condition' => self::encodeCondition($data),
                'target' => [
                    'option' => (string) $data['target_option'],
                    'values' => array_values(array_map('strval', (array) ($data['target_values'] ?? []))),
                ],
                'message' => CatalogLookups::filterTranslations((array) ($data['message'] ?? [])),
                'priority' => $position,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ], $rule);

            $kept[] = $saved->id;
        }

        foreach ($existing as $rule) {
            if (! in_array($rule->id, $kept, true) && self::decode($rule) !== null) {
                $rule->delete();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function encodeCondition(array $data): array
    {
        $leaves = [];

        foreach (array_values((array) ($data['conditions'] ?? [])) as $condition) {
            $operator = (string) ($condition['operator'] ?? 'in');
            $leaf = ['option' => (string) $condition['option']];

            $leaf[$operator] = match ($operator) {
                'in', 'not_in' => array_values(array_map('strval', (array) ($condition['values'] ?? []))),
                'filled', 'empty' => true,
                default => is_numeric($condition['value'] ?? null) ? $condition['value'] + 0 : 0,
            };

            $leaves[] = $leaf;
        }

        if (count($leaves) === 1) {
            return $leaves[0];
        }

        return [(($data['match'] ?? 'all') === 'any' ? 'any' : 'all') => $leaves];
    }

    /**
     * @return array<string, mixed>|null null when the builder cannot represent the rule
     */
    private static function decode(OptionRule $rule): ?array
    {
        $condition = $rule->condition;
        $match = 'all';

        if (array_key_exists('all', $condition) || array_key_exists('any', $condition)) {
            $match = array_key_exists('any', $condition) ? 'any' : 'all';
            $nodes = (array) ($condition[$match] ?? []);
        } else {
            $nodes = [$condition];
        }

        $conditions = [];
        foreach ($nodes as $node) {
            $leaf = is_array($node) ? self::decodeLeaf($node) : null;
            if ($leaf === null) {
                return null;
            }
            $conditions[] = $leaf;
        }

        if ($conditions === [] || ! isset($rule->target['option'])) {
            return null;
        }

        return [
            'rule_id' => $rule->public_id,
            'match' => $match,
            'conditions' => $conditions,
            'target_option' => (string) $rule->target['option'],
            'target_values' => array_values((array) ($rule->target['values'] ?? [])),
            'message' => $rule->getTranslations('message'),
            'is_active' => $rule->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     */
    private static function decodeLeaf(array $node): ?array
    {
        if (! isset($node['option']) || ! is_string($node['option'])) {
            return null;
        }

        $operators = array_values(array_intersect(array_keys($node), self::LEAF_OPERATORS));
        if (count($operators) !== 1 || count($node) !== 2) {
            return null;
        }

        $operator = $operators[0];
        $operand = $node[$operator];

        if (in_array($operator, ['filled', 'empty'], true) && $operand !== true) {
            return null;
        }

        return [
            'option' => $node['option'],
            'operator' => $operator,
            'values' => in_array($operator, ['in', 'not_in'], true) ? array_values(array_map('strval', (array) $operand)) : [],
            'value' => in_array($operator, ['gt', 'gte', 'lt', 'lte'], true) ? $operand : null,
        ];
    }
}
