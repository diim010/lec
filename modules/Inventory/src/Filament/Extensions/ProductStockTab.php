<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Extensions;

use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Filament\Resources\StockItems\StockItemResource;

/**
 * Read-only "Stock" tab for the product form (docs/ux/admin-ia.md §5.1): per-variant, per-warehouse
 * on-hand / reserved / available with a link to the full stock screen. Self-contained: it is handed the product
 * record by the form and reads the catalog's variant table by name, so Inventory never imports Catalog internals.
 *
 * Registered by the application, not by Inventory (see the report):
 *
 *   ProductFormExtensions::tab(fn (): Tab => ProductStockTab::make(), sort: 30, key: 'inventory');
 */
final class ProductStockTab
{
    public static function make(): Tab
    {
        return Tab::make(__('inventory::product_tab.title'))
            ->icon(Heroicon::OutlinedSquare3Stack3d)
            ->visible(fn (): bool => Gate::allows('viewAny', StockItem::class))
            ->badge(fn (?Model $record): ?string => ($low = self::lowCount($record)) > 0 ? (string) $low : null)
            ->badgeColor('danger')
            ->schema([
                Html::make(fn (?Model $record): Htmlable => view('inventory::filament.product-stock', self::data($record))),
            ]);
    }

    private static function lowCount(?Model $product): int
    {
        if ($product === null || ! $product->exists) {
            return 0;
        }

        return StockItem::query()->lowStock()->whereIn('variant_id', self::variantIds($product))->count();
    }

    /**
     * @return list<int>
     */
    private static function variantIds(Model $product): array
    {
        return DB::table('catalog_product_variants')->where('product_id', $product->getKey())->whereNull('deleted_at')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @return array{saved: bool, rows: list<array{sku: string, active: bool, items: list<StockItem>, on_hand: string, reserved: string, available: string, url: string}>}
     */
    private static function data(?Model $product): array
    {
        if ($product === null || ! $product->exists) {
            return ['saved' => false, 'rows' => []];
        }

        $variants = DB::table('catalog_product_variants')
            ->where('product_id', $product->getKey())
            ->whereNull('deleted_at')
            ->orderBy('position')->orderBy('id')
            ->get(['id', 'sku', 'is_active']);

        $items = StockItem::query()->with('warehouse')->whereIn('variant_id', $variants->pluck('id')->all())->get()->groupBy('variant_id');

        $rows = [];
        foreach ($variants as $variant) {
            /** @var Collection<int, StockItem> $stock */
            $stock = $items->get($variant->id, collect());
            $rows[] = [
                'sku' => (string) $variant->sku,
                'active' => (bool) $variant->is_active,
                'items' => $stock->sortBy(fn (StockItem $item): string => $item->warehouse->code)->values()->all(),
                'on_hand' => (string) $stock->reduce(fn (string $sum, StockItem $item): string => bcadd($sum, (string) $item->on_hand, 4), '0'),
                'reserved' => (string) $stock->reduce(fn (string $sum, StockItem $item): string => bcadd($sum, (string) $item->reserved, 4), '0'),
                'available' => (string) $stock->reduce(fn (string $sum, StockItem $item): string => bcadd($sum, (string) $item->available, 4), '0'),
                'url' => StockItemResource::getUrl('index', ['tableSearch' => (string) $variant->sku]),
            ];
        }

        return ['saved' => true, 'rows' => $rows];
    }
}
