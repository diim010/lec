<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Calculation\Quantity;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;

/**
 * Bulk upsert of tiers into one price list (API PUT .../prices, CSV import, product "Prices" tab).
 * A row is identified by (variant, min_quantity, valid_from); existing rows are updated, others
 * created. All-or-nothing: any invalid row aborts the whole batch and nothing is written.
 */
final class UpsertPrices extends Action
{
    public const MAX_ROWS = 1000;

    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly CurrencyProvider $currencies,
    ) {}

    /**
     * @param  list<array{variant_id: int, min_quantity?: string|int|float|null, amount: int, compare_at_amount?: int|null, valid_from?: string|null, valid_to?: string|null}>  $rows
     * @return array{created: int, updated: int}
     */
    public function handle(PriceList $list, array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw new DomainRuleViolation(__('pricing::errors.too_many_rows', ['max' => self::MAX_ROWS]), 'price-batch-too-large', 422);
        }

        $normalised = $this->normalise($rows);
        $variantIds = array_values(array_unique(array_column($normalised, 'variant_id')));

        $missing = array_diff($variantIds, array_keys($this->catalog->findVariants($variantIds)));
        if ($missing !== []) {
            throw new DomainRuleViolation(__('pricing::errors.variant_missing'), 'price-variant-missing', 422, ['variant_ids' => array_values($missing)]);
        }

        return DB::transaction(function () use ($list, $normalised, $variantIds): array {
            PriceList::query()->whereKey($list->id)->lockForUpdate()->first();

            /** @var array<int, list<Price>> $existing */
            $existing = Price::query()->where('price_list_id', $list->id)->whereIn('variant_id', $variantIds)->get()->groupBy('variant_id')->map->all()->all();
            $scale = $this->currencies->decimals($list->currency);
            $created = $updated = 0;

            activity()->withoutLogging(function () use ($list, $normalised, &$existing, $scale, &$created, &$updated): void {
                foreach ($normalised as $index => $row) {
                    $match = $this->findMatch($existing[$row['variant_id']] ?? [], $row);
                    $siblings = array_filter($existing[$row['variant_id']] ?? [], fn (Price $p): bool => $p !== $match);

                    foreach ($siblings as $other) {
                        if ($this->overlaps($other, $row)) {
                            throw new DomainRuleViolation(__('pricing::errors.price_overlap_row', ['row' => $index + 1]), 'price-overlap', 409, ['row' => $index]);
                        }
                    }

                    $price = $match ?? new Price;
                    $price->fill([
                        'price_list_id' => $list->id,
                        'variant_id' => $row['variant_id'],
                        'min_quantity' => $row['min_quantity'],
                        'price' => Money::ofMinor($row['amount'], $list->currency, $scale),
                        'compare_at' => $row['compare_at_amount'] === null ? null : Money::ofMinor($row['compare_at_amount'], $list->currency, $scale),
                        'valid_from' => $row['valid_from'],
                        'valid_to' => $row['valid_to'],
                    ])->save();

                    if ($match === null) {
                        $created++;
                        $existing[$row['variant_id']][] = $price;
                    } else {
                        $updated++;
                    }
                }
            });

            activity()->performedOn($list)->withProperties(['created' => $created, 'updated' => $updated])->log('prices upserted');

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{variant_id: int, min_quantity: string, amount: int, compare_at_amount: ?int, valid_from: ?CarbonImmutable, valid_to: ?CarbonImmutable}>
     */
    private function normalise(array $rows): array
    {
        $result = [];
        $seen = [];

        foreach (array_values($rows) as $index => $row) {
            $quantity = (string) ($row['min_quantity'] ?? '1');
            $amount = (int) $row['amount'];
            $compare = isset($row['compare_at_amount']) ? (int) $row['compare_at_amount'] : null;
            try {
                $from = blank($row['valid_from'] ?? null) ? null : CarbonImmutable::parse((string) $row['valid_from']);
                $to = blank($row['valid_to'] ?? null) ? null : CarbonImmutable::parse((string) $row['valid_to']);
            } catch (\Throwable) {
                throw new DomainRuleViolation(__('pricing::errors.invalid_row', ['row' => $index + 1]), 'price-invalid-row', 422, ['row' => $index]);
            }

            if (! Quantity::isValid($quantity) || $amount < 0 || $amount > 9_000_000_000_000_000 || ($compare !== null && ($compare < 0 || $compare > 9_000_000_000_000_000)) || ($from !== null && $to !== null && $to->lessThanOrEqualTo($from))) {
                throw new DomainRuleViolation(__('pricing::errors.invalid_row', ['row' => $index + 1]), 'price-invalid-row', 422, ['row' => $index]);
            }

            $quantity = bcadd($quantity, '0', 4);
            $key = implode('|', [(int) $row['variant_id'], $quantity, $from?->toIso8601String()]);
            if (isset($seen[$key])) {
                throw new DomainRuleViolation(__('pricing::errors.duplicate_row', ['row' => $index + 1]), 'price-duplicate-row', 422, ['row' => $index]);
            }
            $seen[$key] = true;

            $result[] = ['variant_id' => (int) $row['variant_id'], 'min_quantity' => $quantity, 'amount' => $amount, 'compare_at_amount' => $compare, 'valid_from' => $from, 'valid_to' => $to];
        }

        return $result;
    }

    /**
     * @param  list<Price>  $candidates
     * @param  array<string, mixed>  $row
     */
    private function findMatch(array $candidates, array $row): ?Price
    {
        foreach ($candidates as $price) {
            if (bccomp((string) $price->min_quantity, $row['min_quantity'], 4) !== 0) {
                continue;
            }

            $sameStart = $price->valid_from === null
                ? $row['valid_from'] === null
                : ($row['valid_from'] !== null && $price->valid_from->equalTo($row['valid_from']));

            if ($sameStart) {
                return $price;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function overlaps(Price $other, array $row): bool
    {
        if (bccomp((string) $other->min_quantity, $row['min_quantity'], 4) !== 0) {
            return false;
        }

        $startsBeforeOtherEnds = $other->valid_to === null || $row['valid_from'] === null || $row['valid_from']->lessThan($other->valid_to);
        $endsAfterOtherStarts = $other->valid_from === null || $row['valid_to'] === null || $other->valid_from->lessThan($row['valid_to']);

        return $startsBeforeOtherEnds && $endsAfterOtherStarts;
    }
}
