<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockMovements\Pages;

use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Filament\Resources\StockMovements\StockMovementResource;
use Modules\Inventory\Filament\Support\StockLookups;

final class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    /**
     * @param  Builder<StockMovement>  $query
     * @return Paginator<int, StockMovement>|CursorPaginator<int, StockMovement>
     */
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        $page = parent::paginateTableQuery($query);
        $items = collect($page->items());

        StockLookups::preloadVariantNames($items->map(fn (StockMovement $movement): int => $movement->variant_id)->all());
        StockLookups::preloadUserNames($items->map(fn (StockMovement $movement): ?int => $movement->created_by)->all());

        return $page;
    }
}
