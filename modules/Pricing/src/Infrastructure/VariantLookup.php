<?php

declare(strict_types=1);

namespace Modules\Pricing\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Data\VariantData;
use Modules\Catalog\Domain\Contracts\ProductCatalog;

/**
 * Variant public id <-> internal id for the Pricing API. ProductCatalog has no lookup by public id
 * yet, so ids are resolved by a table-name-only query (no Catalog model) — see the change request in
 * the Pricing report. Variant read models are fetched in one batch per request and kept in a small cache.
 */
final class VariantLookup
{
    /** @var array<int, VariantData> */
    private array $variants = [];

    public function __construct(private readonly ProductCatalog $catalog) {}

    /**
     * @param  list<string>  $publicIds
     * @return array<string, int> public id => internal id (unknown ids are absent)
     */
    public function idsByPublicId(array $publicIds): array
    {
        if ($publicIds === []) {
            return [];
        }

        return DB::table('catalog_product_variants')
            ->whereIn('public_id', array_values(array_unique($publicIds)))
            ->whereNull('deleted_at')
            ->pluck('id', 'public_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, int> upper-cased SKU => internal id (unknown SKUs are absent)
     */
    public function idsBySku(array $skus): array
    {
        $skus = array_values(array_unique(array_map('mb_strtoupper', $skus)));

        if ($skus === []) {
            return [];
        }

        return DB::table('catalog_product_variants')
            ->whereRaw('upper(sku) in ('.implode(',', array_fill(0, count($skus), '?')).')', $skus)
            ->whereNull('deleted_at')
            ->pluck('id', 'sku')
            ->mapWithKeys(fn (mixed $id, string $sku): array => [mb_strtoupper($sku) => (int) $id])
            ->all();
    }

    /**
     * @param  list<int>  $ids
     */
    public function prime(array $ids): void
    {
        $missing = array_values(array_diff(array_unique($ids), array_keys($this->variants)));

        if ($missing !== []) {
            $this->variants += $this->catalog->findVariants($missing);
        }
    }

    public function find(int $id): ?VariantData
    {
        $this->prime([$id]);

        return $this->variants[$id] ?? null;
    }
}
