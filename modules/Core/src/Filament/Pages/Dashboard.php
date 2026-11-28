<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Modules\Core\Filament\Dashboard\DashboardPeriod;

/**
 * Role-based dashboard (docs/ux/admin-ia.md §4). Widgets come from every enabled module's
 * src/Filament/Widgets and read the shared period through InteractsWithDashboardPeriod.
 */
final class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        // Numeric preset keys must not be spread: PHP reindexes them to 0..3 and the
        // selected radio then no longer matches the stored "30" value.
        $presets = [];
        foreach (DashboardPeriod::PRESETS as $days) {
            $presets[$days] = __('core::dashboard.period.days', ['days' => $days]);
        }
        $presets[DashboardPeriod::CUSTOM] = __('core::dashboard.period.custom');

        return $schema
            ->columns(['md' => 4, 'xl' => 6])
            ->components([
                ToggleButtons::make('period')
                    ->hiddenLabel()
                    ->options($presets)
                    ->default(DashboardPeriod::DEFAULT_PRESET)
                    ->live()
                    ->grouped()
                    ->columnSpan(['md' => 2, 'xl' => 2]),
                DatePicker::make('from')
                    ->label(__('core::dashboard.period.from'))
                    ->native(false)
                    ->live()
                    ->maxDate(fn (Get $get): mixed => $get('to') ?: now())
                    ->visible(fn (Get $get): bool => $get('period') === DashboardPeriod::CUSTOM),
                DatePicker::make('to')
                    ->label(__('core::dashboard.period.to'))
                    ->native(false)
                    ->live()
                    ->minDate(fn (Get $get): mixed => $get('from'))
                    ->maxDate(now())
                    ->visible(fn (Get $get): bool => $get('period') === DashboardPeriod::CUSTOM),
            ]);
    }

    /**
     * The account card is not dashboard content: KPIs come first (docs/ux/admin-ia.md §4).
     *
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return array_values(array_filter(
            parent::getWidgets(),
            fn (mixed $widget): bool => $widget !== AccountWidget::class,
        ));
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];
    }
}
