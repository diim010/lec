<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Core\Filament\Dashboard\InteractsWithDashboardPeriod;
use Modules\Inventory\Filament\Dashboard\InventoryHealthSnapshot;
use Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use Modules\Inventory\Filament\Resources\StockMovements\StockMovementResource;

/**
 * Stock health at a glance (docs/ux/admin-ia.md §4). Shortage cards link to the matching
 * list tabs; the movement card is the only one that reacts to the dashboard period.
 */
final class InventoryHealthStats extends StatsOverviewWidget
{
    use AuthorizesDashboardWidget;
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 20;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 2;

    protected int|array|null $columns = 2;

    protected function getHeading(): string
    {
        return __('inventory::dashboard.heading');
    }

    public static function dashboardKey(): string
    {
        return 'inventory.health';
    }

    public static function dashboardPermission(): string
    {
        return 'inventory.stock.view';
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $health = InventoryHealthSnapshot::for($this->period());
        $format = fn (int $value): string => Number::format($value, locale: app()->getLocale());
        $quantity = Number::format((float) $health->available, maxPrecision: 4, locale: app()->getLocale());

        return [
            Stat::make(__('inventory::dashboard.available'), $quantity)
                ->description(__('inventory::dashboard.available_description', [
                    'positions' => $format($health->positions),
                    'warehouses' => $format($health->warehouses),
                ]))
                ->icon(Heroicon::OutlinedCube)
                ->color('primary')
                ->url(StockItemResource::getUrl('index')),

            Stat::make(__('inventory::dashboard.low'), $format($health->lowStock))
                ->description($health->lowStock === 0
                    ? __('inventory::dashboard.low_none')
                    : __('inventory::dashboard.low_description', ['share' => $health->lowShare()]))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($health->lowStock > 0 ? 'warning' : 'success')
                ->url(StockItemResource::getUrl('index', ['tab' => 'low'])),

            Stat::make(__('inventory::dashboard.out'), $format($health->outOfStock))
                ->description($health->outOfStock === 0
                    ? __('inventory::dashboard.out_none')
                    : __('inventory::dashboard.out_description'))
                ->icon(Heroicon::OutlinedXCircle)
                ->color($health->outOfStock > 0 ? 'danger' : 'success')
                ->url(StockItemResource::getUrl('index', ['tab' => 'out'])),

            Stat::make(__('inventory::dashboard.movements'), $format($health->movements))
                ->description(__('inventory::dashboard.movements_description', ['days' => $this->period()->days()]))
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('info')
                ->chart(array_map(fn (int $count): float => (float) $count, $health->movementsPerBucket))
                ->chartColor('info')
                ->url(StockMovementResource::getUrl('index')),
        ];
    }
}
