<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockItems\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Concerns\LinksListStateFromQuery;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Filament\Actions\ReceiveStockAction;
use Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use Modules\Inventory\Filament\Support\StockLookups;

final class ListStockItems extends ListRecords
{
    use LinksListStateFromQuery;

    protected static string $resource = StockItemResource::class;

    protected function getHeaderActions(): array
    {
        return [ReceiveStockAction::make()];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $count = fn (callable $scope): int => $scope(StockItem::query())->count();

        return [
            'all' => Tab::make(__('inventory::stock.tabs.all')),
            'low' => Tab::make(__('inventory::stock.tabs.low'))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->badge(fn (): int => $count(self::lowStock(...)))->badgeColor('danger')->deferBadge()
                ->modifyQueryUsing(self::lowStock(...)),
            'out' => Tab::make(__('inventory::stock.tabs.out'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('available', '<=', 0)),
            'negative' => Tab::make(__('inventory::stock.tabs.negative'))
                ->badge(fn (): int => $count(fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('on_hand', '<', 0)->orWhere('available', '<', 0))))->badgeColor('danger')->deferBadge()
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(fn (Builder $w) => $w->where('on_hand', '<', 0)->orWhere('available', '<', 0))),
            'reserved' => Tab::make(__('inventory::stock.tabs.reserved'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('reserved', '>', 0)),
        ];
    }

    /**
     * Product names come from the catalog contract: fetch them for the whole page at once.
     *
     * @param  Builder<StockItem>  $query
     * @return Paginator<int, StockItem>|CursorPaginator<int, StockItem>
     */
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        $page = parent::paginateTableQuery($query);

        StockLookups::preloadVariantNames(collect($page->items())->map(fn (StockItem $item): int => $item->variant_id)->all());

        return $page;
    }

    /**
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    private static function lowStock(Builder $query): Builder
    {
        return $query->lowStock();
    }
}
