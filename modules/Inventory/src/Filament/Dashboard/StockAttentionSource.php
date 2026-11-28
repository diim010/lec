<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Dashboard;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Filament\Dashboard\Attention\AttentionItem;
use Modules\Core\Filament\Dashboard\Attention\AttentionSource;
use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use Modules\Inventory\Filament\Support\StockLookups;

/**
 * Out-of-stock and below-reorder-point positions for the dashboard's "needs attention" feed.
 * The list is capped so one busy module cannot crowd every other source out of the shortlist.
 */
final class StockAttentionSource implements AttentionSource
{
    private const LIMIT = 6;

    public function canView(): bool
    {
        return Gate::allows('viewAny', StockItem::class);
    }

    /**
     * @return iterable<AttentionItem>
     */
    public function items(DashboardPeriod $period): iterable
    {
        $items = StockItem::query()
            ->with('warehouse:id,code')
            ->where(fn ($query) => $query
                ->where('available', '<=', 0)
                ->orWhere(fn ($low) => $low
                    ->where('available', '>', 0)
                    ->lowStock()))
            ->orderByRaw('case when available <= 0 then 0 else 1 end')
            ->orderBy('available')
            ->orderBy('sku')
            ->limit(self::LIMIT)
            ->get();

        StockLookups::preloadVariantNames($items->pluck('variant_id')->all());

        foreach ($items as $item) {
            $available = (string) $item->available;
            $out = Quantity::compare($available, '0') <= 0;
            $negative = Quantity::compare($available, '0') < 0;
            $sku = strtoupper($item->sku);
            $name = StockLookups::variantName($item->variant_id) ?: $item->sku;

            yield new AttentionItem(
                id: 'inventory.stock.'.$item->id,
                type: __('inventory::dashboard.attention.type'),
                title: $name,
                detail: __(
                    'inventory::dashboard.attention.'.($negative ? 'negative_detail' : ($out ? 'out_detail' : 'low_detail')),
                    [
                        'sku' => $sku,
                        'warehouse' => (string) $item->warehouse?->code,
                        'point' => Quantity::format($item->low_stock_threshold),
                    ],
                ),
                color: $out ? 'danger' : 'warning',
                priority: $negative ? 3 : ($out ? 5 : 25),
                metric: Quantity::format($available),
                url: StockItemResource::getUrl('index', [
                    'tab' => $out ? 'out' : 'low',
                    'search' => $item->sku,
                ]),
                timestamp: $item->last_movement_at,
            );
        }
    }
}
