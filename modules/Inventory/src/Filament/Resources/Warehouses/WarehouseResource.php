<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\Warehouses;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\WarehouseCluster;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\EditWarehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\ListWarehouses;
use Modules\Inventory\Filament\Resources\Warehouses\Schemas\WarehouseForm;
use Modules\Inventory\Filament\Resources\Warehouses\Tables\WarehousesTable;
use Modules\Inventory\Filament\Support\StockLookups;

final class WarehouseResource extends Resource
{
    protected static ?string $model = Warehouse::class;

    protected static ?string $cluster = WarehouseCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::BuildingStorefront;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('inventory::warehouses.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory::warehouses.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Warehouse ? $record->code.' — '.StockLookups::translated($record->getTranslations('name')) : null;
    }

    public static function form(Schema $schema): Schema
    {
        return WarehouseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WarehousesTable::configure($table);
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['code'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarehouses::route('/'),
            'create' => CreateWarehouse::route('/create'),
            'edit' => EditWarehouse::route('/{record}/edit'),
        ];
    }
}
