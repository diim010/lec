<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Pricing\Domain\Models\PriceList;

/**
 * Select options for the Pricing admin screens. Channels, customer groups, categories, brands and
 * variants belong to other modules, which expose no list contracts yet, so they are read by
 * table name only (never through their models) — see the change requests in the Pricing report.
 * No caching on purpose: each call is one cheap query.
 */
final class PricingLookups
{
    /**
     * @return array<int, string>
     */
    public static function channelOptions(): array
    {
        return self::translated('loc_channels', 'code');
    }

    /**
     * @return array<int, string>
     */
    public static function customerGroupOptions(): array
    {
        return self::translated('cust_customer_groups', 'code');
    }

    /**
     * @return array<int, string>
     */
    public static function brandOptions(): array
    {
        return self::translated('catalog_brands', 'code', softDeletes: true);
    }

    /**
     * Category id => breadcrumb ("Одежда › Футболки").
     *
     * @return array<int, string>
     */
    public static function categoryOptions(): array
    {
        $rows = DB::table('catalog_categories')->whereNull('deleted_at')->get(['id', 'name', 'path']);
        $names = $rows->mapWithKeys(fn (object $r): array => [(int) $r->id => self::label($r->name, (string) $r->id)]);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row->id] = collect(array_filter(explode('/', (string) $row->path)))
                ->map(fn (string $id): string => (string) ($names[(int) $id] ?? $id))
                ->implode(' › ');
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /**
     * Active price lists for selects ("code — name (CUR)"), optionally of one currency and without one list.
     *
     * @return array<int, string>
     */
    public static function priceListOptions(?string $currency = null, ?int $exceptId = null, bool $sameCurrency = true): array
    {
        return PriceList::query()
            ->when($currency !== null, fn ($q) => $sameCurrency ? $q->where('currency', $currency) : $q->where('currency', '!=', $currency))
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (PriceList $l): array => [$l->id => "{$l->code} — {$l->getTranslation('name', app()->getLocale())} ({$l->currency})"])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function currencyOptions(): array
    {
        return app(CurrencyProvider::class)->activeOptions();
    }

    /**
     * Variant id => "SKU — name" matching the search (SKU prefix/infix or product name), for async selects.
     *
     * @param  list<int>|null  $onlyIds  restrict to these variants (product tab)
     * @return array<int, string>
     */
    public static function searchVariants(string $search, ?array $onlyIds = null, int $limit = 30): array
    {
        $needle = '%'.addcslashes(mb_strtoupper(trim($search)), '\\%_').'%';

        return DB::table('catalog_product_variants as v')
            ->join('catalog_products as p', 'p.id', '=', 'v.product_id')
            ->whereNull('v.deleted_at')
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('v.id', $onlyIds ?: [0]))
            ->when(trim($search) !== '', fn ($q) => $q->where(fn ($inner) => $inner->whereRaw('upper(v.sku) like ?', [$needle])->orWhereRaw('upper(p.name::text) like ?', [$needle])))
            ->orderBy('v.sku')
            ->limit($limit)
            ->get(['v.id', 'v.sku', 'v.name as variant_name', 'p.name as product_name'])
            ->mapWithKeys(fn (object $r): array => [(int) $r->id => $r->sku.' — '.(self::label($r->variant_name, '') ?: self::label($r->product_name, ''))])
            ->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function variantLabels(array $ids): array
    {
        return self::searchVariants('', $ids ?: [0], count($ids) ?: 1);
    }

    /**
     * Variant ids of a product (the product tab lists prices of exactly these).
     *
     * @return list<int>
     */
    public static function variantIdsOfProduct(int $productId): array
    {
        return DB::table('catalog_product_variants')->where('product_id', $productId)->whereNull('deleted_at')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Customer id => "Name <email>" matching the search (name or e-mail), for async selects.
     *
     * @return array<int, string>
     */
    public static function searchCustomers(string $search, int $limit = 30): array
    {
        $needle = '%'.addcslashes(mb_strtolower(trim($search)), '\\%_').'%';

        return DB::table('cust_customers')
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereRaw('lower(email) like ?', [$needle])->orWhereRaw("lower(first_name || ' ' || last_name) like ?", [$needle]))
            ->orderBy('email')
            ->limit($limit)
            ->get(['id', 'email', 'first_name', 'last_name'])
            ->mapWithKeys(fn (object $c): array => [(int) $c->id => trim("{$c->first_name} {$c->last_name}")." <{$c->email}>"])
            ->all();
    }

    public static function customerLabel(int $id): ?string
    {
        $c = DB::table('cust_customers')->where('id', $id)->first(['email', 'first_name', 'last_name']);

        return $c === null ? null : trim("{$c->first_name} {$c->last_name}")." <{$c->email}>";
    }

    /**
     * Decodes a translatable jsonb column value for the current locale (fallback: any translation, then $fallback).
     */
    public static function label(mixed $json, string $fallback): string
    {
        $values = is_string($json) ? (json_decode($json, true) ?: []) : (array) $json;
        $locale = app()->getLocale();

        return (string) ($values[$locale] ?? $values[config('app.fallback_locale', 'en')] ?? self::firstTranslation($values) ?? $fallback);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function firstTranslation(array $values): ?string
    {
        $first = collect($values)->filter()->first();

        return $first === null ? null : (string) $first;
    }

    /**
     * @return array<int, string>
     */
    private static function translated(string $table, string $codeColumn, bool $softDeletes = false): array
    {
        return DB::table($table)
            ->when($softDeletes, fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy($codeColumn)
            ->get(['id', $codeColumn, 'name'])
            ->mapWithKeys(fn (object $r): array => [(int) $r->id => self::label($r->name, (string) $r->{$codeColumn})])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();
    }
}
