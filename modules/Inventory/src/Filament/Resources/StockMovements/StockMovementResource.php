<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockMovements;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Clusters\WarehouseCluster;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Filament\Resources\StockMovements\Pages\ListStockMovements;
use Modules\Inventory\Filament\Resources\StockMovements\Tables\StockMovementsTable;

/**
 * The immutable ledger (docs/ux/admin-ia.md §5.7): read-only, newest first, cursor-paginated. A correction is a
 * reversing movement posted through the "Reverse" action, never an edit.
 */
final class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $cluster = WarehouseCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ArrowsRightLeft;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('inventory::movements.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory::movements.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return StockMovementsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['warehouse', 'stockItem']);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockMovements::route('/')];
    }
}
