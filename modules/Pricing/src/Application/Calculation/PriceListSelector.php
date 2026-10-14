<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Data\PriceListData;
use Modules\Pricing\Domain\Contracts\PriceListResolver;
use Modules\Pricing\Domain\Enums\PriceListType;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;

/**
 * Picks the price list for a context (PRC-001): matching assignments ordered by specificity
 * (company > customer > group > channel) then priority, preferring a list in the context currency;
 * otherwise the default list = an unassigned retail list. Constant number of queries.
 */
final class PriceListSelector implements PriceListResolver
{
    public function __construct(private readonly CurrencyProvider $currencies) {}

    public function resolve(CommerceContext $context): PriceListData
    {
        $assigned = $this->assignedLists($context);

        $list = $assigned->first(fn (PriceList $l): bool => $l->currency === $context->currency);

        if ($list === null) {
            $defaults = $this->defaultLists();
            $list = $defaults->first(fn (PriceList $l): bool => $l->currency === $context->currency)
                ?? $assigned->first()
                ?? $defaults->first(fn (PriceList $l): bool => $l->currency === $this->currencies->base())
                ?? $defaults->first();
        }

        return $list !== null
            ? PriceListMapper::toData($list)
            : throw new DomainRuleViolation(__('pricing::errors.no_price_list'), 'no-price-list', 422);
    }

    /**
     * Lists assigned to the context, most specific first.
     *
     * @return \Illuminate\Support\Collection<int, PriceList>
     */
    private function assignedLists(CommerceContext $context): \Illuminate\Support\Collection
    {
        $matches = fn (string $column, ?int $value): \Closure => fn ($q) => $value === null
            ? $q->whereNull($column)
            : $q->where(fn ($inner) => $inner->whereNull($column)->orWhere($column, $value));

        return PriceListAssignment::query()
            ->whereHas('priceList', fn ($q) => $q->effective())
            ->where($matches('channel_id', $context->channelId))
            ->where($matches('customer_group_id', $context->customerGroupId))
            ->where($matches('customer_id', $context->customerId))
            ->where($matches('company_id', $context->companyId))
            ->with('priceList')
            ->get()
            ->sortBy([
                fn (PriceListAssignment $a, PriceListAssignment $b): int => $b->specificity() <=> $a->specificity(),
                fn (PriceListAssignment $a, PriceListAssignment $b): int => $b->priority <=> $a->priority,
                fn (PriceListAssignment $a, PriceListAssignment $b): int => $a->id <=> $b->id,
            ])
            ->map(fn (PriceListAssignment $a): PriceList => $a->priceList)
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, PriceList>
     */
    private function defaultLists(): \Illuminate\Support\Collection
    {
        return PriceList::query()
            ->effective()
            ->where('type', PriceListType::Retail->value)
            ->whereDoesntHave('assignments')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();
    }
}
