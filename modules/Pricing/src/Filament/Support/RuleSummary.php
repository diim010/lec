<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceRule;

/**
 * Human-readable summaries of price rules for tables. Lookup maps are loaded once per table render
 * and passed in, so rows never query.
 */
final class RuleSummary
{
    /**
     * @param  array<int, string>  $groups
     * @param  array<int, string>  $channels
     * @param  array<int, string>  $categories
     * @param  array<int, string>  $brands
     */
    public function __construct(
        private readonly array $groups,
        private readonly array $channels,
        private readonly array $categories,
        private readonly array $brands,
    ) {}

    public static function load(): self
    {
        return new self(
            PricingLookups::customerGroupOptions(),
            PricingLookups::channelOptions(),
            PricingLookups::categoryOptions(),
            PricingLookups::brandOptions(),
        );
    }

    public function action(PriceRule $rule): string
    {
        $action = $rule->action;
        $type = PriceRuleActionType::tryFrom((string) ($action['type'] ?? ''));

        return match ($type) {
            PriceRuleActionType::PercentOff => '−'.($action['value'] ?? '0').' %',
            PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice => ($type === PriceRuleActionType::FixedOff ? '− ' : '= ').$this->amounts((array) ($action['amounts'] ?? [])),
            PriceRuleActionType::TierTable => collect((array) ($action['tiers'] ?? []))->map(fn (array $t): string => "≥ {$t['min_qty']}: −{$t['percent']} %")->implode(' · '),
            null => '—',
        };
    }

    /**
     * @return list<string>
     */
    public function conditions(PriceRule $rule): array
    {
        $c = $rule->conditions;
        $names = fn (array $map, string $key): string => collect((array) ($c[$key] ?? []))->map(fn (mixed $id): string => $map[(int) $id] ?? '#'.$id)->implode(', ');

        return array_values(array_filter([
            ! empty($c['customer_group_ids']) ? __('pricing::rules.summary.groups', ['names' => $names($this->groups, 'customer_group_ids')]) : null,
            ! empty($c['channel_ids']) ? __('pricing::rules.summary.channels', ['names' => $names($this->channels, 'channel_ids')]) : null,
            ! empty($c['category_ids']) ? __('pricing::rules.summary.categories', ['names' => $names($this->categories, 'category_ids')]) : null,
            ! empty($c['brand_ids']) ? __('pricing::rules.summary.brands', ['names' => $names($this->brands, 'brand_ids')]) : null,
            ! empty($c['product_ids']) ? __('pricing::rules.summary.products', ['count' => count((array) $c['product_ids'])]) : null,
            isset($c['min_quantity']) ? __('pricing::rules.summary.min_quantity', ['qty' => rtrim(rtrim((string) $c['min_quantity'], '0'), '.')]) : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $amounts  currency => minor units
     */
    private function amounts(array $amounts): string
    {
        return collect($amounts)->map(fn (mixed $minor, string $currency): string => Money::ofMinor((int) $minor, $currency)->format())->implode(' / ');
    }
}
