<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Dashboard;

use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Read model for the stock health widget. Snapshot numbers ignore the period (stock is a
 * moving balance); the movement count is the one period-bound figure, so the widget still
 * responds to the dashboard filter without pretending to have historical balances.
 */
final readonly class InventoryHealthSnapshot
{
    /**
     * @param  list<int>  $movementsPerBucket
     */
    public function __construct(
        public int $positions,
        public int $warehouses,
        public string $available,
        public int $lowStock,
        public int $outOfStock,
        public int $movements,
        public array $movementsPerBucket,
    ) {}

    public static function for(DashboardPeriod $period): self
    {
        $counts = StockItem::query()
            ->selectRaw(
                'count(*) as positions,
                 count(distinct warehouse_id) as warehouses,
                 coalesce(sum(available), 0) as available,
                 count(*) filter (where low_stock_threshold is not null and available <= low_stock_threshold) as low_stock,
                 count(*) filter (where available <= 0) as out_of_stock',
            )
            ->first();

        return new self(
            positions: (int) $counts->positions,
            warehouses: (int) $counts->warehouses,
            available: Quantity::format((string) $counts->available),
            lowStock: (int) $counts->low_stock,
            outOfStock: (int) $counts->out_of_stock,
            movements: StockMovement::query()
                ->whereBetween('occurred_at', [$period->start, $period->end])
                ->count(),
            movementsPerBucket: $period->countPerBucket(StockMovement::query(), 'occurred_at'),
        );
    }

    public function lowShare(): int
    {
        return $this->positions === 0 ? 0 : (int) round($this->lowStock / $this->positions * 100);
    }
}
