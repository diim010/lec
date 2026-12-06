<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;

final class ScheduleArticleAction extends Action
{
    public function handle(Article $article, Carbon $scheduledAt): Article
    {
        if ((bool) config('social.kill_switch', false)) {
            throw new DomainRuleViolation('Publishing is paused by the kill switch.', status: 409);
        }

        if (! in_array($article->status, [ArticleStatus::Approved, ArticleStatus::Scheduled], true)) {
            throw new DomainRuleViolation('Only approved articles can be scheduled.', status: 409);
        }

        if ($scheduledAt->lessThanOrEqualTo(Carbon::now())) {
            throw new DomainRuleViolation('Articles must be scheduled in the future.', status: 422);
        }

        $article->status = ArticleStatus::Scheduled;
        $article->scheduled_at = $scheduledAt;
        $article->save();

        return $article;
    }
}
