<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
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
        $presets = [];
        foreach (DashboardPeriod::PRESETS as $days) {
            $presets[(string) $days] = __('core::dashboard.period.days', ['days' => $days]);
        }

        return $schema
            ->columns(['md' => 4, 'xl' => 6])
            ->components([
                ToggleButtons::make('period')
                    ->hiddenLabel()
                    ->options([...$presets, DashboardPeriod::CUSTOM => __('core::dashboard.period.custom')])
                    ->default((string) DashboardPeriod::DEFAULT_PRESET)
                    ->grouped()
                    ->columnSpan(['md' => 2, 'xl' => 2]),
                DatePicker::make('from')
                    ->label(__('core::dashboard.period.from'))
                    ->native(false)
                    ->maxDate(fn (Get $get): mixed => $get('to') ?: now())
                    ->visible(fn (Get $get): bool => $get('period') === DashboardPeriod::CUSTOM),
                DatePicker::make('to')
                    ->label(__('core::dashboard.period.to'))
                    ->native(false)
                    ->minDate(fn (Get $get): mixed => $get('from'))
                    ->maxDate(now())
                    ->visible(fn (Get $get): bool => $get('period') === DashboardPeriod::CUSTOM),
            ]);
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];
    }
}
