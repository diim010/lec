<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;

final class SubmitArticleAction extends Action
{
    public function handle(Article $article): Article
    {
        if (! in_array($article->status, [ArticleStatus::Draft, ArticleStatus::Review], true)) {
            throw new DomainRuleViolation('Only draft or review articles can be submitted for review.', status: 409);
        }

        $article->status = ArticleStatus::Review;
        $article->save();

        return $article;
    }
}
