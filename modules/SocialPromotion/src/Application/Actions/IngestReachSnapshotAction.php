<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;

final class IngestReachSnapshotAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): ReachSnapshot
    {
        $scopeType = (string) ($data['scope_type'] ?? '');
        $scopeId = (int) ($data['scope_id'] ?? 0);
        $date = (string) ($data['date'] ?? '');

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new DomainRuleViolation('Reach snapshots require a valid Y-m-d date.', status: 422);
        }

        $model = match ($scopeType) {
            'channel' => Channel::query()->find($scopeId),
            'post' => Post::query()->find($scopeId),
            'article' => Article::query()->find($scopeId),
            'keyword' => Keyword::query()->find($scopeId),
            'campaign' => Campaign::query()->find($scopeId),
            default => throw new DomainRuleViolation('Unsupported reach scope.', status: 422),
        };

        if ($model === null) {
            throw new DomainRuleViolation('Reach scope does not exist.', status: 422);
        }

        $identity = [
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'date' => $date,
            'source' => (string) ($data['source'] ?? 'manual'),
            'source_ref' => (string) ($data['source_ref'] ?? ''),
        ];

        $metrics = Arr::only($data, ['reach', 'impressions', 'clicks', 'engagements']);
        foreach ($metrics as $metric => $value) {
            if ($value !== null && (int) $value < 0) {
                throw new DomainRuleViolation('Reach metric ['.$metric.'] cannot be negative.', status: 422);
            }
        }
        $metrics['clicks'] ??= 0;

        return ReachSnapshot::query()->updateOrCreate($identity, $metrics);
    }
}
