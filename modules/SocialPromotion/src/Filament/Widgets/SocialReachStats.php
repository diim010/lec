<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Modules\Core\Filament\Dashboard\AuthorizesDashboardWidget;
use Modules\Core\Filament\Dashboard\InteractsWithDashboardPeriod;
use Modules\SocialPromotion\Application\Actions\CalculateReachSummaryAction;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;

/**
 * Reach and engagement counters for the selected reporting scope. Absent provider
 * feeds stay null and are rendered as "not measured", never as a misleading zero.
 */
final class SocialReachStats extends StatsOverviewWidget
{
    use AuthorizesDashboardWidget;
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 40;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 5;

    public static function dashboardKey(): string
    {
        return 'social.reach';
    }

    public static function dashboardPermission(): string
    {
        return 'social.metrics.view';
    }

    protected function getHeading(): string
    {
        return __('social::insights.heading');
    }

    protected function getDescription(): string
    {
        return __('social::insights.description');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $period = $this->period();
        $scope = $this->scope();
        $summary = $scope === null
            ? null
            : app(CalculateReachSummaryAction::class)->handle($scope[0], $scope[1], $period->days());

        $notMeasured = __('social::insights.not_measured');
        $integer = static fn (?int $value): string => $value === null
            ? $notMeasured
            : Number::format($value, locale: app()->getLocale());
        $percent = static fn (?float $value): string => $value === null
            ? $notMeasured
            : Number::format($value, maxPrecision: 2, locale: app()->getLocale()).'%';
        $description = __('social::insights.period_days', ['days' => $period->days()]);

        return [
            Stat::make(__('social::insights.reach'), $integer($summary?->reach))
                ->description($description)
                ->icon(Heroicon::OutlinedUsers)
                ->color($summary?->reach === null ? 'gray' : 'primary'),
            Stat::make(__('social::insights.impressions'), $integer($summary?->impressions))
                ->description($description)
                ->icon(Heroicon::OutlinedEye)
                ->color($summary?->impressions === null ? 'gray' : 'info'),
            Stat::make(__('social::insights.clicks'), $integer($summary === null ? null : $summary->clicks))
                ->description($description)
                ->icon(Heroicon::OutlinedCursorArrowRays)
                ->color($summary === null || $summary->clicks === 0 ? 'gray' : 'success'),
            Stat::make(__('social::insights.ctr'), $percent($summary?->ctr))
                ->description($description)
                ->icon(Heroicon::OutlinedChartBar)
                ->color($summary?->ctr === null ? 'gray' : 'info'),
            Stat::make(__('social::insights.engagements'), $integer($summary?->engagements))
                ->description($description)
                ->icon(Heroicon::OutlinedHeart)
                ->color($summary?->engagements === null ? 'gray' : 'success'),
        ];
    }

    /**
     * Resolves the selected scope to the newest relevant record. Administrative
     * reporting never displays personal data — only IDs and aggregate counters.
     *
     * @return array{string, int}|null
     */
    private function scope(): ?array
    {
        $scope = (string) ($this->pageFilters['scope'] ?? 'channel');

        return match ($scope) {
            'campaign' => ($campaign = Campaign::query()->latest('created_at')->first()) === null ? null : ['campaign', (int) $campaign->id],
            'post' => ($post = Post::query()->latest('created_at')->first()) === null ? null : ['post', (int) $post->id],
            'article' => ($article = Article::query()->latest('created_at')->first()) === null ? null : ['article', (int) $article->id],
            'keyword' => ($keyword = Keyword::query()->where('is_active', true)->orderByDesc('weight')->first()) === null ? null : ['keyword', (int) $keyword->id],
            default => ($channel = Channel::query()->where('is_active', true)->orderBy('code')->first()) === null ? null : ['channel', (int) $channel->id],
        };
    }
}
