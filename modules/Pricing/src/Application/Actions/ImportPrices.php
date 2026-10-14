<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * Imports prices pasted from a spreadsheet: one row per line, columns separated by TAB or ";":
 *
 *   SKU ; min quantity ; price ; compare-at price ; valid from ; valid to
 *
 * Prices are in major units ("1999.90"). Min quantity (default 1) and the last three columns are
 * optional. A first line starting with "sku" is treated as a header. All-or-nothing: the first
 * problems are reported and nothing is written.
 */
final class ImportPrices extends Action
{
    public function __construct(
        private readonly VariantLookup $variants,
        private readonly CurrencyProvider $currencies,
    ) {}

    /**
     * @return array{created: int, updated: int}
     */
    public function handle(PriceList $list, string $text): array
    {
        $lines = array_values(array_filter(preg_split('/\R/', trim($text)) ?: [], fn (string $l): bool => trim($l) !== ''));

        if ($lines !== [] && str_starts_with(mb_strtolower(trim($lines[0])), 'sku')) {
            array_shift($lines);
        }

        if ($lines === []) {
            throw new DomainRuleViolation(__('pricing::errors.import_empty'), 'price-import-empty', 422);
        }

        if (count($lines) > UpsertPrices::MAX_ROWS) {
            throw new DomainRuleViolation(__('pricing::errors.too_many_rows', ['max' => UpsertPrices::MAX_ROWS]), 'price-batch-too-large', 422);
        }

        $parsed = array_map(fn (string $line): array => array_map('trim', preg_split('/\t|;/', $line) ?: []), $lines);
        $ids = $this->variants->idsBySku(array_column($parsed, 0));
        $decimals = $this->currencies->decimals($list->currency);

        $rows = [];
        $errors = [];

        foreach ($parsed as $index => $cells) {
            $number = $index + 1;
            $variantId = $ids[mb_strtoupper($cells[0] ?? '')] ?? null;
            $price = $this->minor($cells[2] ?? '', $list->currency, $decimals);
            $compareRaw = $cells[3] ?? '';
            $compare = $compareRaw === '' ? null : $this->minor($compareRaw, $list->currency, $decimals);

            if ($variantId === null || $price === null || ($compareRaw !== '' && $compare === null) || ! $this->isDate($cells[4] ?? '') || ! $this->isDate($cells[5] ?? '')) {
                $errors[] = __('pricing::errors.import_line', ['line' => $number, 'sku' => $cells[0] ?? '']);

                continue;
            }

            $rows[] = [
                'variant_id' => $variantId,
                'min_quantity' => ($cells[1] ?? '') === '' ? '1' : str_replace(',', '.', $cells[1]),
                'amount' => $price,
                'compare_at_amount' => $compare,
                'valid_from' => ($cells[4] ?? '') === '' ? null : $cells[4],
                'valid_to' => ($cells[5] ?? '') === '' ? null : $cells[5],
            ];
        }

        if ($errors !== []) {
            throw new DomainRuleViolation(implode("\n", array_slice($errors, 0, 5)).(count($errors) > 5 ? "\n…" : ''), 'price-import-invalid', 422, ['errors' => $errors]);
        }

        return UpsertPrices::make()->handle($list, $rows);
    }

    private function minor(string $value, string $currency, int $decimals): ?int
    {
        if (preg_match('/^\d{1,13}([.,]\d{1,4})?$/', $value) !== 1) {
            return null;
        }

        return Money::of(str_replace(',', '.', $value), $currency, $decimals)->minor;
    }

    private function isDate(string $value): bool
    {
        return $value === '' || (preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2})?$/', $value) === 1 && strtotime($value) !== false);
    }
}
