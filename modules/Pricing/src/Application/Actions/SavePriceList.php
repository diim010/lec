<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Domain\Enums\RoundingStrategy;
use Modules\Pricing\Domain\Models\PriceList;

/**
 * Creates or updates a price list and guards its structural invariants: a parent shares the list's
 * currency and never forms a cycle; the conversion source exists and has another currency;
 * the currency of a list that already holds prices is frozen.
 */
final class SavePriceList extends Action
{
    /**
     * @param  array<string, mixed>  $data  attributes with internal ids (parent_id, conversion.source_price_list_id)
     */
    public function handle(?PriceList $list, array $data): PriceList
    {
        $list ??= new PriceList;

        if (isset($data['currency'])) {
            $data['currency'] = strtoupper((string) $data['currency']);
        }
        $currency = (string) ($data['currency'] ?? $list->currency);

        if ($list->exists && $currency !== $list->currency && $list->prices()->exists()) {
            throw new DomainRuleViolation(__('pricing::errors.currency_locked'), 'price-list-currency-locked', 409);
        }

        if (($data['parent_id'] ?? null) !== null) {
            $this->assertParent($list, (int) $data['parent_id'], $currency);
        }

        if (array_key_exists('conversion', $data) || array_key_exists('auto_convert', $data)) {
            $autoConvert = (bool) ($data['auto_convert'] ?? $list->auto_convert);
            $conversion = $this->normaliseConversion($list, $data['conversion'] ?? $list->conversion, $currency);

            if ($autoConvert && ($conversion['source_price_list_id'] ?? null) === null) {
                throw new DomainRuleViolation(__('pricing::errors.conversion_source_required'), 'price-list-conversion-source', 422);
            }

            $data['conversion'] = $conversion === [] ? null : $conversion;
        }

        return DB::transaction(function () use ($list, $data): PriceList {
            $list->fill($data)->save();

            return $list;
        });
    }

    private function assertParent(PriceList $list, int $parentId, string $currency): void
    {
        $parent = PriceList::query()->find($parentId)
            ?? throw new DomainRuleViolation(__('pricing::errors.parent_missing'), 'price-list-parent-missing', 422);

        if ($parent->currency !== $currency) {
            throw new DomainRuleViolation(__('pricing::errors.parent_currency'), 'price-list-parent-currency', 422);
        }

        for ($node = $parent, $guard = 0; $node !== null && $guard < 20; $node = $node->parent_id === null ? null : PriceList::query()->find($node->parent_id), $guard++) {
            if ($list->exists && $node->id === $list->id) {
                throw new DomainRuleViolation(__('pricing::errors.parent_cycle'), 'price-list-cycle', 422);
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $conversion
     * @return array<string, mixed>
     */
    private function normaliseConversion(PriceList $list, ?array $conversion, string $currency): array
    {
        $conversion ??= [];
        $clean = [];

        if (($source = $conversion['source_price_list_id'] ?? null) !== null) {
            $sourceList = PriceList::query()->find((int) $source)
                ?? throw new DomainRuleViolation(__('pricing::errors.conversion_source_missing'), 'price-list-conversion-source', 422);

            if (($list->exists && $sourceList->id === $list->id) || $sourceList->currency === $currency) {
                throw new DomainRuleViolation(__('pricing::errors.conversion_source_currency'), 'price-list-conversion-source', 422);
            }

            $clean['source_price_list_id'] = $sourceList->id;
        }

        if (isset($conversion['markup_percent']) && $conversion['markup_percent'] !== '') {
            $markup = (string) $conversion['markup_percent'];
            if (! is_numeric($markup) || bccomp($markup, '-90', 4) < 0 || bccomp($markup, '1000', 4) > 0) {
                throw new DomainRuleViolation(__('pricing::errors.markup_range'), 'price-list-markup', 422);
            }
            $clean['markup_percent'] = $markup;
        }

        $rounding = (array) ($conversion['rounding'] ?? []);
        $raw = $rounding['strategy'] ?? '';
        $strategy = $raw instanceof RoundingStrategy ? $raw : RoundingStrategy::tryFrom((string) $raw);
        if ($strategy !== null && $strategy !== RoundingStrategy::None) {
            $clean['rounding'] = match ($strategy) {
                RoundingStrategy::Ending => ['strategy' => 'ending', 'ending' => max(0, min(99, (int) ($rounding['ending'] ?? 99)))],
                RoundingStrategy::Step => ['strategy' => 'step', 'step' => max(1, min(1_000_000, (int) ($rounding['step'] ?? 1)))],
            };
        }

        return $clean;
    }
}
