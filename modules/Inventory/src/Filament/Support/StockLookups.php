<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Option lists and name lookups for the stock screens. Other modules' data is read through their public
 * contracts (ProductCatalog) or, for plain reference lists, by table name: their models are off limits.
 */
final class StockLookups
{
    /** @var array<int, string> */
    private static array $variantNames = [];

    /** @var array<int, string> */
    private static array $userNames = [];

    /**
     * @return array<int, string> warehouse id => "CODE — name"
     */
    public static function warehouses(bool $activeOnly = false): array
    {
        return Warehouse::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('priority')->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => $warehouse->code.' — '.self::translated($warehouse->getTranslations('name'))])
            ->all();
    }

    /**
     * @return array<int, string> channel id => localized name
     */
    public static function channels(): array
    {
        return DB::table('loc_channels')->whereNull('deleted_at')->orderBy('id')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => self::translated(self::json($row->name)) ?: $row->code])
            ->all();
    }

    /**
     * @return array<string, string> ISO code => localized name
     */
    public static function countries(): array
    {
        return DB::table('loc_countries')->where('is_active', true)->get(['code', 'name'])
            ->mapWithKeys(fn (object $row): array => [$row->code => self::translated(self::json($row->name)) ?: $row->code])
            ->sort()
            ->all();
    }

    /**
     * Variant search for receipt forms (by SKU), straight from the catalog table.
     *
     * @return array<int, string> variant id => "SKU — name"
     */
    public static function searchVariants(string $term): array
    {
        $rows = DB::table('catalog_product_variants')
            ->whereNull('deleted_at')
            ->where('sku', 'ilike', '%'.addcslashes($term, '%_\\').'%')
            ->orderBy('sku')
            ->limit(50)
            ->pluck('sku', 'id');

        self::preloadVariantNames($rows->keys()->map(fn ($id): int => (int) $id)->all());

        return $rows->mapWithKeys(fn (string $sku, int|string $id): array => [(int) $id => $sku.' — '.self::variantName((int) $id)])->all();
    }

    public static function variantLabel(?int $variantId): ?string
    {
        if ($variantId === null) {
            return null;
        }

        $sku = DB::table('catalog_product_variants')->where('id', $variantId)->value('sku');

        return $sku === null ? null : $sku.' — '.self::variantName($variantId);
    }

    /**
     * Resolves product names for a whole table page with one catalog call instead of one per row.
     *
     * @param  iterable<int>  $variantIds
     */
    public static function preloadVariantNames(iterable $variantIds): void
    {
        $missing = [];
        foreach ($variantIds as $id) {
            if (! array_key_exists($id, self::$variantNames)) {
                $missing[$id] = $id;
            }
        }

        if ($missing === []) {
            return;
        }

        $found = app(ProductCatalog::class)->findVariants(array_values($missing));

        foreach ($missing as $id) {
            self::$variantNames[$id] = isset($found[$id]) ? self::translated($found[$id]->name) : '';
        }
    }

    public static function variantName(int $variantId): string
    {
        self::preloadVariantNames([$variantId]);

        return self::$variantNames[$variantId] ?? '';
    }

    /**
     * Author names for ledger rows (Identity users are referenced by id only; the table is read by name).
     *
     * @param  iterable<int|null>  $userIds
     */
    public static function preloadUserNames(iterable $userIds): void
    {
        $missing = collect($userIds)->filter()->unique()->reject(fn (int $id): bool => array_key_exists($id, self::$userNames))->values()->all();

        if ($missing === []) {
            return;
        }

        $found = DB::table('users')->whereIn('id', $missing)->pluck('name', 'id');

        foreach ($missing as $id) {
            self::$userNames[$id] = (string) ($found[$id] ?? '');
        }
    }

    public static function userName(?int $userId): string
    {
        if ($userId === null) {
            return '';
        }

        self::preloadUserNames([$userId]);

        return self::$userNames[$userId] ?? '';
    }

    /**
     * @param  array<string, mixed>  $translations
     */
    public static function translated(array $translations): string
    {
        $locale = app()->getLocale();
        $text = $translations[$locale] ?? $translations[config('app.fallback_locale', 'en')] ?? (reset($translations) ?: '');

        return is_string($text) ? $text : '';
    }

    public static function flush(): void
    {
        self::$variantNames = [];
        self::$userNames = [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(mixed $value): array
    {
        return is_string($value) ? (array) json_decode($value, true) : (array) $value;
    }
}
