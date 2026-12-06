<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use Modules\SocialPromotion\Filament\Widgets\SocialReachStats;
use UnitEnum;

final class SocialInsightsPage extends Page
{
    use HasFiltersForm;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-insights';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament-panels::pages.page';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.insights');
    }

    public function getTitle(): string
    {
        return __('social::insights.heading');
    }

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ResourcePolicy::check($user, 'social.metrics.view');
    }

    public function filtersForm(Schema $schema): Schema
    {
        $presets = [];
        foreach (DashboardPeriod::PRESETS as $days) {
            $presets[$days] = __('core::dashboard.period.days', ['days' => $days]);
        }

        return $schema
            ->columns(['md' => 2])
            ->components([
                ToggleButtons::make('period')
                    ->hiddenLabel()
                    ->options($presets)
                    ->default(DashboardPeriod::DEFAULT_PRESET)
                    ->live()
                    ->grouped(),
                Select::make('scope')
                    ->label(__('social::insights.scope'))
                    ->options(SocialLookups::scopeTypes())
                    ->default('channel')
                    ->live(),
            ]);
    }

    /**
     * @return array<class-string<SocialReachStats>>
     */
    protected function getHeaderWidgets(): array
    {
        return [SocialReachStats::class];
    }
}
