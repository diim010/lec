<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Customer\Filament\Dashboard\CustomerSnapshot;

/**
 * Current customer split by group. Horizontal bars keep long localized group names readable
 * and stay legible when the segment count grows past the three seeded groups.
 */
final class CustomerMixChart extends ChartWidget
{
    use AuthorizesDashboardWidget;

    protected static ?int $sort = 40;

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = 2;

    /** @var list<array{label: string, count: int}>|null */
    private ?array $groups = null;

    public function getHeading(): string|Htmlable|null
    {
        return __('customer::dashboard.groups_heading');
    }

    public function getDescription(): string|Htmlable|null
    {
        return __('customer::dashboard.groups_description');
    }

    public static function dashboardKey(): string
    {
        return 'customer.mix';
    }

    public static function dashboardPermission(): ?string
    {
        return 'customer.customers.view';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $groups = $this->groups();

        return [
            'datasets' => [
                [
                    'label' => __('customer::dashboard.groups_dataset'),
                    'data' => array_map(fn (array $group): int => $group['count'], $groups),
                    // Fixed brand hue: the chart paints on a canvas, where the theme's
                    // CSS-variable defaults cannot follow light and dark mode.
                    'backgroundColor' => 'rgba(76, 111, 224, 0.85)',
                    'borderColor' => '#234FC4',
                    'borderWidth' => 0,
                    'borderRadius' => 4,
                    'maxBarThickness' => 28,
                ],
            ],
            'labels' => array_map(fn (array $group): string => $group['label'], $groups),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
                'y' => [
                    'grid' => ['display' => false],
                ],
            ],
            'plugins' => [
                'legend' => ['display' => false],
            ],
        ];
    }

    public function isEmpty(): bool
    {
        return $this->groups() === [];
    }

    public function getChartAssistiveContent(): string|Htmlable|null
    {
        return collect($this->groups())
            ->map(fn (array $group): string => $group['label'].': '.$group['count'])
            ->implode('; ');
    }

    public function getEmptyStateHeading(): string|Htmlable
    {
        return __('customer::dashboard.groups_empty_heading');
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        return __('customer::dashboard.groups_empty_description');
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function groups(): array
    {
        return $this->groups ??= CustomerSnapshot::groups();
    }
}
