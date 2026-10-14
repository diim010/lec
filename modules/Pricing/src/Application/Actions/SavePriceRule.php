<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceRule;

/**
 * Creates or updates a price rule: drops blank conditions, keeps only the keys of the chosen action
 * type and rejects overlapping / out-of-range tiers (PRC-003).
 */
final class SavePriceRule extends Action
{
    private const CONDITION_KEYS = ['customer_group_ids', 'category_ids', 'brand_ids', 'product_ids', 'channel_ids'];

    /**
     * @param  array<string, mixed>  $data  attributes with internal ids
     */
    public function handle(?PriceRule $rule, array $data): PriceRule
    {
        $rule ??= new PriceRule;

        if (($data['price_list_id'] ?? null) !== null && ! PriceList::query()->whereKey((int) $data['price_list_id'])->exists()) {
            throw new DomainRuleViolation(__('pricing::errors.rule_list_missing'), 'price-rule-list-missing', 422);
        }

        if (array_key_exists('conditions', $data)) {
            $data['conditions'] = $this->conditions((array) $data['conditions']);
        }

        if (array_key_exists('action', $data) || ! $rule->exists) {
            $data['action'] = $this->action((array) ($data['action'] ?? []));
        }

        return DB::transaction(function () use ($rule, $data): PriceRule {
            $rule->fill($data)->save();

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $conditions
     * @return array<string, mixed>
     */
    private function conditions(array $conditions): array
    {
        $clean = [];

        foreach (self::CONDITION_KEYS as $key) {
            $ids = array_values(array_unique(array_map('intval', array_filter((array) ($conditions[$key] ?? []), 'is_numeric'))));
            if ($ids !== []) {
                $clean[$key] = $ids;
            }
        }

        $min = $conditions['min_quantity'] ?? null;
        if (is_numeric($min) && bccomp((string) $min, '0', 4) > 0) {
            $clean['min_quantity'] = bcadd((string) $min, '0', 4);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function action(array $action): array
    {
        $type = PriceRuleActionType::tryFrom((string) ($action['type'] ?? ''))
            ?? throw new DomainRuleViolation(__('pricing::errors.rule_action_type'), 'price-rule-action', 422);

        return match ($type) {
            PriceRuleActionType::PercentOff => ['type' => $type->value, 'value' => $this->percent($action['value'] ?? null)],
            PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice => ['type' => $type->value, 'amounts' => $this->amounts($action['amounts'] ?? [])],
            PriceRuleActionType::TierTable => ['type' => $type->value, 'tiers' => $this->tiers((array) ($action['tiers'] ?? []))],
        };
    }

    private function percent(mixed $value): string
    {
        if (! is_numeric($value) || bccomp((string) $value, '0', 4) < 0 || bccomp((string) $value, '100', 4) > 0) {
            throw new DomainRuleViolation(__('pricing::errors.rule_percent'), 'price-rule-percent', 422);
        }

        return rtrim(rtrim(bcadd((string) $value, '0', 4), '0'), '.') ?: '0';
    }

    /**
     * @return array<string, string>
     */
    private function amounts(mixed $amounts): array
    {
        $clean = [];

        foreach ((array) $amounts as $currency => $minor) {
            if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1 || preg_match('/^\d{1,16}$/', (string) $minor) !== 1) {
                throw new DomainRuleViolation(__('pricing::errors.rule_amounts'), 'price-rule-amounts', 422);
            }

            $clean[$currency] = (string) (int) $minor;
        }

        if ($clean === []) {
            throw new DomainRuleViolation(__('pricing::errors.rule_amounts'), 'price-rule-amounts', 422);
        }

        return $clean;
    }

    /**
     * @param  array<int, mixed>  $tiers
     * @return list<array{min_qty: string, percent: string}>
     */
    private function tiers(array $tiers): array
    {
        $clean = [];
        $seen = [];

        foreach ($tiers as $tier) {
            $min = (array) $tier;
            $quantity = $min['min_qty'] ?? null;

            if (! is_numeric($quantity) || bccomp((string) $quantity, '0', 4) <= 0) {
                throw new DomainRuleViolation(__('pricing::errors.rule_tier_quantity'), 'price-rule-tiers', 422);
            }

            $quantity = bcadd((string) $quantity, '0', 4);
            if (isset($seen[$quantity])) {
                throw new DomainRuleViolation(__('pricing::errors.rule_tier_overlap'), 'price-rule-tiers', 422);
            }
            $seen[$quantity] = true;

            $clean[] = ['min_qty' => rtrim(rtrim($quantity, '0'), '.'), 'percent' => $this->percent($min['percent'] ?? null)];
        }

        if ($clean === []) {
            throw new DomainRuleViolation(__('pricing::errors.rule_tiers_required'), 'price-rule-tiers', 422);
        }

        usort($clean, fn (array $a, array $b): int => bccomp($a['min_qty'], $b['min_qty'], 4));

        return $clean;
    }
}
