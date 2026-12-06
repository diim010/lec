<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\Core\Filament\Dashboard\InteractsWithDashboardPeriod;
use Modules\Customer\Filament\Dashboard\CustomerSnapshot;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;

/**
 * Customer base at a glance (docs/ux/admin-ia.md §4). Segments link to the matching list
 * tabs; acquisition compares the selected period with the one before it.
 */
final class CustomerHealthStats extends StatsOverviewWidget
{
    use AuthorizesDashboardWidget;
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 30;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 2;

    protected int|array|null $columns = 2;

    protected function getHeading(): string
    {
        return __('customer::dashboard.heading');
    }

    public static function dashboardKey(): string
    {
        return 'customer.health';
    }

    public static function dashboardPermission(): string
    {
        return 'customer.customers.view';
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $customers = CustomerSnapshot::for($this->period());
        $format = fn (int $value): string => Number::format($value, locale: app()->getLocale());
        $index = CustomerResource::getUrl('index');

        $change = DashboardPeriod::change($customers->new, $customers->previousNew);
        $newDescription = $change === null
            ? __('customer::dashboard.new_description', ['days' => $this->period()->days()])
            : __('core::dashboard.vs_previous', [
                'change' => ($change > 0 ? '+' : '').Number::format($change, maxPrecision: 1, locale: app()->getLocale()).'%',
            ]);

        return [
            Stat::make(__('customer::dashboard.total'), $format($customers->total))
                ->description(__('customer::dashboard.total_description', [
                    'persons' => $format($customers->persons),
                    'businesses' => $format($customers->businesses),
                ]))
                ->icon(Heroicon::OutlinedUsers)
                ->color('primary')
                ->chart(array_map(fn (int $count): float => (float) $count, $customers->newPerBucket))
                ->chartColor('primary')
                ->url($index),

            Stat::make(__('customer::dashboard.new'), $format($customers->new))
                ->description($newDescription)
                ->icon(Heroicon::OutlinedUserPlus)
                ->color($customers->new > 0 ? 'success' : 'gray')
                ->url($index),

            Stat::make(__('customer::dashboard.businesses'), $format($customers->businesses))
                ->description(__('customer::dashboard.businesses_description', ['share' => $customers->businessShare()]))
                ->icon(Heroicon::OutlinedBuildingOffice2)
                ->color('warning')
                ->url(CustomerResource::getUrl('index', ['tab' => 'businesses'])),

            Stat::make(__('customer::dashboard.marketing'), $format($customers->marketing))
                ->description(__('customer::dashboard.marketing_description', ['share' => $customers->marketingShare()]))
                ->icon(Heroicon::OutlinedMegaphone)
                ->color('success')
                ->url(CustomerResource::getUrl('index', ['tab' => 'marketing'])),
        ];
    }
}
