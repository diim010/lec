<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Dashboard;

use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Core\Filament\Dashboard\Attention\AttentionItem;
use Modules\Core\Filament\Dashboard\Attention\AttentionSource;
use Modules\Core\Filament\Dashboard\DashboardPeriod;

/**
 * Unpublished products for the dashboard's "needs attention" feed, newest changes first.
 * Every row links to the edit form when allowed, otherwise to the filtered draft list.
 */
final class DraftProductsAttentionSource implements AttentionSource
{
    private const LIMIT = 5;

    public function canView(): bool
    {
        return Gate::allows('viewAny', Product::class);
    }

    /**
     * @return iterable<AttentionItem>
     */
    public function items(DashboardPeriod $period): iterable
    {
        $products = Product::query()
            ->where('status', ProductStatus::Draft->value)
            ->orderByDesc('updated_at')
            ->limit(self::LIMIT)
            ->get(['id', 'public_id', 'sku', 'name', 'updated_at']);

        foreach ($products as $product) {
            yield new AttentionItem(
                id: 'catalog.product.draft.'.$product->id,
                type: __('catalog::dashboard.attention.type'),
                title: trim((string) $product->name) ?: $product->sku,
                detail: __('catalog::dashboard.attention.draft_detail', ['sku' => strtoupper($product->sku)]),
                color: 'warning',
                priority: 30,
                metric: __('catalog::dashboard.attention.draft_metric'),
                url: Gate::allows('update', $product)
                    ? ProductResource::getUrl('edit', ['record' => $product])
                    : ProductResource::getUrl('index', ['tab' => ProductStatus::Draft->value, 'search' => $product->sku]),
                timestamp: $product->updated_at,
            );
        }
    }
}
