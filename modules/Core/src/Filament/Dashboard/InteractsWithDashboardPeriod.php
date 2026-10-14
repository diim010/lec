<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard;

use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Reads the dashboard's period filter (Modules\Core\Filament\Pages\Dashboard).
 */
trait InteractsWithDashboardPeriod
{
    use InteractsWithPageFilters;

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilters($this->pageFilters);
    }
}
