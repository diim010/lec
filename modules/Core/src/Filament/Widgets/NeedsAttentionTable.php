<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Widgets;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Support\Htmlable;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Core\Filament\Dashboard\Attention\AttentionFeed;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Core\Filament\Dashboard\DashboardWidgets;
use Modules\Core\Filament\Dashboard\InteractsWithDashboardPeriod;

/**
 * Unified triage list (docs/ux/admin-ia.md §4): the modules decide what is actionable through
 * AttentionSource, this table only ranks and links it. It is shown to a user who may see at
 * least one source, so granting a module's view permission also reveals its rows here.
 */
final class NeedsAttentionTable extends TableWidget
{
    use AuthorizesDashboardWidget;
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 50;

    protected int|string|array $columnSpan = 'full';

    public static function dashboardKey(): string
    {
        return 'needs_attention';
    }

    public static function canView(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if (ResourcePolicy::check($user, DashboardWidgets::permission(self::dashboardKey()))) {
            return true;
        }

        return app(AttentionFeed::class)->hasVisibleSources();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('core::dashboard.attention.heading'))
            ->description(__('core::dashboard.attention.description'))
            ->records(fn (): array => app(AttentionFeed::class)->records($this->period()))
            ->columns([
                TextColumn::make('type')
                    ->label(__('core::dashboard.attention.columns.source'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('title')
                    ->label(__('core::dashboard.attention.columns.item'))
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (array $record): string => (string) $record['detail']),
                TextColumn::make('metric')
                    ->label(__('core::dashboard.attention.columns.metric'))
                    ->badge()
                    ->color(fn (array $record): string => (string) $record['color'])
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('timestamp')
                    ->label(__('core::dashboard.attention.columns.when'))
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder('—')
                    ->alignEnd(),
            ])
            ->recordUrl(fn (array $record): ?string => $record['url'] ?? null)
            ->recordActions([
                Action::make('open')
                    ->label(__('core::dashboard.attention.open'))
                    ->icon(Heroicon::OutlinedArrowUpRight)
                    ->url(fn (array $record): ?string => $record['url'] ?? null)
                    ->visible(fn (array $record): bool => filled($record['url'] ?? null)),
            ])
            ->paginated(false)
            ->searchable(false)
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->emptyStateHeading(__('core::dashboard.attention.empty_heading'))
            ->emptyStateDescription(__('core::dashboard.attention.empty_description'));
    }

    protected function getTableHeading(): string|Htmlable|null
    {
        return __('core::dashboard.attention.heading');
    }
}
