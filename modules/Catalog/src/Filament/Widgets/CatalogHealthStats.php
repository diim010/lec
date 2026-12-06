<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Filament\Dashboard\CatalogHealthSnapshot;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Core\Filament\Dashboard\InteractsWithDashboardPeriod;

/**
 * Catalog quality at a glance (docs/ux/admin-ia.md §4, CatalogHealthStats). Every card that
 * represents work links straight to the matching list tab.
 */
final class CatalogHealthStats extends StatsOverviewWidget
{
    use AuthorizesDashboardWidget;
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 2;

    protected int|array|null $columns = 2;

    protected function getHeading(): string
    {
        return __('catalog::dashboard.heading');
    }

    public static function dashboardKey(): string
    {
        return 'catalog.health';
    }

    public static function dashboardPermission(): string
    {
        return 'catalog.products.view';
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $health = CatalogHealthSnapshot::for($this->period());
        $format = fn (int $value): string => Number::format($value, locale: app()->getLocale());
        $index = ProductResource::getUrl('index');

        return [
            Stat::make(__('catalog::dashboard.total'), $format($health->total))
                ->description(__('catalog::dashboard.total_description', ['added' => $format($health->added)]))
                ->icon(Heroicon::OutlinedCube)
                ->color('primary')
                ->chart(array_map(fn (int $count): float => (float) $count, $health->newPerBucket))
                ->chartColor('primary')
                ->url($index),

            Stat::make(__('catalog::dashboard.active'), $format($health->active))
                ->description(__('catalog::dashboard.active_description', ['share' => $health->activeShare()]))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->url(ProductResource::getUrl('index', ['tab' => ProductStatus::Active->value])),

            Stat::make(__('catalog::dashboard.drafts'), $format($health->drafts))
                ->description(__('catalog::dashboard.drafts_description'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color($health->drafts > 0 ? 'warning' : 'gray')
                ->url(ProductResource::getUrl('index', ['tab' => ProductStatus::Draft->value])),

            Stat::make(__('catalog::dashboard.translations'), $format($health->missingTranslations))
                ->description($health->missingTranslations === 0
                    ? __('catalog::dashboard.translations_complete')
                    : __('catalog::dashboard.translations_missing', ['locale' => strtoupper((string) $health->missingLocale)]))
                ->icon(Heroicon::OutlinedLanguage)
                ->color($health->missingTranslations > 0 ? 'danger' : 'success'),
        ];
    }
}
