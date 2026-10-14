<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceRule;

/**
 * Maps a rule between its stored JSON (conditions/action) and the structured form fields
 * (percent input, per-currency amount rows, tier rows) so editors never see raw JSON.
 */
final class PriceRuleFormState
{
    /**
     * @return array<string, mixed>
     */
    public static function fill(PriceRule $rule): array
    {
        $action = $rule->action;
        $type = PriceRuleActionType::tryFrom((string) ($action['type'] ?? ''));

        return [
            ...$rule->attributesToArray(),
            'action_type' => $type?->value,
            'action_value' => $action['value'] ?? null,
            'action_amounts' => collect((array) ($action['amounts'] ?? []))
                ->map(fn (mixed $minor, string $currency): array => ['currency' => $currency, 'amount' => (int) $minor])
                ->values()->all(),
            'action_tiers' => array_values((array) ($action['tiers'] ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  form state (amount rows already dehydrated to minor units)
     * @return array<string, mixed>  attributes for SavePriceRule
     */
    public static function toAttributes(array $data): array
    {
        $type = self::value($data['action_type'] ?? null);

        $action = ['type' => $type];
        match (PriceRuleActionType::tryFrom($type)) {
            PriceRuleActionType::PercentOff => $action['value'] = (string) ($data['action_value'] ?? ''),
            PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice => $action['amounts'] = collect((array) ($data['action_amounts'] ?? []))
                ->filter(fn (array $row): bool => filled($row['currency'] ?? null) && filled($row['amount'] ?? null))
                ->mapWithKeys(fn (array $row): array => [(string) $row['currency'] => (string) $row['amount']])
                ->all(),
            PriceRuleActionType::TierTable => $action['tiers'] = array_values(array_map(
                fn (array $row): array => ['min_qty' => (string) ($row['min_qty'] ?? ''), 'percent' => (string) ($row['percent'] ?? '')],
                (array) ($data['action_tiers'] ?? []),
            )),
            null => null,
        };

        return [
            'price_list_id' => filled($data['price_list_id'] ?? null) ? (int) $data['price_list_id'] : null,
            'name' => (string) ($data['name'] ?? ''),
            'conditions' => (array) ($data['conditions'] ?? []),
            'action' => $action,
            'priority' => (int) ($data['priority'] ?? 0),
            'stop_processing' => (bool) ($data['stop_processing'] ?? false),
            'valid_from' => $data['valid_from'] ?? null,
            'valid_to' => $data['valid_to'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * Form state of enum-backed fields may arrive as the enum or its value.
     */
    public static function value(mixed $state): string
    {
        return $state instanceof \BackedEnum ? (string) $state->value : (string) $state;
    }
}
