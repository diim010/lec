<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;

final class PublishArticleAction extends Action
{
    public function handle(Article $article, bool $force = false): Article
    {
        if ((bool) config('social.kill_switch', false)) {
            throw new DomainRuleViolation('Publishing is paused by the kill switch.', status: 409);
        }

        if (! in_array($article->status, [ArticleStatus::Approved, ArticleStatus::Scheduled], true)) {
            throw new DomainRuleViolation('Only approved or scheduled articles can be published.', status: 409);
        }

        if (! $force && $article->status === ArticleStatus::Scheduled && $article->scheduled_at?->isFuture()) {
            throw new DomainRuleViolation('This article is not due for publication yet.', status: 409);
        }

        $article->status = ArticleStatus::Published;
        $article->published_at = Carbon::now();
        $article->save();

        return $article;
    }
}
