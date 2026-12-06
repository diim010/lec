<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Application\Data\ReachSummaryData;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;

final class CalculateReachSummaryAction extends Action
{
    public function handle(string $scopeType, int $scopeId, int $periodDays = 30): ReachSummaryData
    {
        if (! in_array($scopeType, ['channel', 'post', 'article', 'keyword', 'campaign'], true)) {
            throw new DomainRuleViolation('Unsupported reach scope.', status: 422);
        }

        $days = max(1, min($periodDays, 365));
        $since = Carbon::now()->subDays($days)->startOfDay();

        $snapshots = ReachSnapshot::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->where('date', '>=', $since->toDateString())
            ->get(['reach', 'impressions', 'engagements', 'clicks']);

        $reach = $this->sumOrNull($snapshots, 'reach');
        $impressions = $this->sumOrNull($snapshots, 'impressions');
        $engagements = $this->sumOrNull($snapshots, 'engagements');

        $linkIds = $this->linkIds($scopeType, $scopeId);
        $clickQuery = ClickEvent::query()->where('occurred_at', '>=', $since);

        if ($scopeType === 'keyword') {
            $clickQuery->where('keyword_id', $scopeId);
        } else {
            $clickQuery->whereIn('link_id', $linkIds);
        }

        $eventClicks = (int) $clickQuery->count();
        $reportedClicks = (int) $snapshots->sum(static fn (ReachSnapshot $snapshot): int => (int) $snapshot->clicks);

        // Provider feeds and first-party redirect events overlap. Take the larger
        // figure instead of adding them, so a click is never counted twice.
        $clicks = max($eventClicks, $reportedClicks);
        $ctr = $impressions !== null && $impressions > 0
            ? round($clicks / $impressions * 100, 2)
            : null;

        return new ReachSummaryData($days, $reach, $impressions, $clicks, $engagements, $ctr);
    }

    /**
     * @param  Collection<int, ReachSnapshot>  $snapshots
     */
    private function sumOrNull(Collection $snapshots, string $field): ?int
    {
        if ($snapshots->isEmpty() || $snapshots->contains(static fn (ReachSnapshot $snapshot): bool => $snapshot->{$field} === null)) {
            return null;
        }

        return (int) $snapshots->sum(static fn (ReachSnapshot $snapshot): int => (int) $snapshot->{$field});
    }

    /**
     * @return list<int>
     */
    private function linkIds(string $scopeType, int $scopeId): array
    {
        $query = Link::query();

        if ($scopeType === 'article') {
            $query->where('article_id', $scopeId);
        } elseif ($scopeType === 'channel') {
            $query->whereIn('post_id', Post::query()->where('channel_id', $scopeId)->select('id'));
        } elseif ($scopeType === 'campaign') {
            $campaign = Campaign::query()->find($scopeId);
            $query->whereIn('post_id', $campaign === null
                ? []
                : Post::query()->where('campaign_code', $campaign->code)->select('id'));
        } else {
            $query->where('post_id', $scopeId);
        }

        return $query->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
