<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockItems;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\WarehouseCluster;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Filament\Resources\StockItems\Pages\ListStockItems;
use Modules\Inventory\Filament\Resources\StockItems\Tables\StockItemsTable;

/**
 * "Stock" (docs/ux/admin-ia.md §5.7): the storekeeper's main screen. Stock is a projection of the ledger, so
 * there is no create/edit/delete: quantities change through the Adjust / Transfer / Receive actions.
 */
final class StockItemResource extends Resource
{
    protected static ?string $model = StockItem::class;

    protected static ?string $cluster = WarehouseCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Square3Stack3d;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'sku';

    public static function getModelLabel(): string
    {
        return __('inventory::stock.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory::stock.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof StockItem ? $record->sku : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return StockItemsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('warehouse');
    }

    /**
     * Danger badge with the number of items at or below their reorder point; hidden at zero.
     */
    public static function getNavigationBadge(): ?string
    {
        $low = StockItem::query()->lowStock()->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('inventory::stock.navigation_badge');
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['sku'];
    }

    public static function getPages(): array
    {
        return ['index' => ListStockItems::route('/')];
    }
}
