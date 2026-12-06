<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;

final class ApproveArticleAction extends Action
{
    public function handle(Article $article, int $approverId, ?string $note = null): Article
    {
        if ($article->status !== ArticleStatus::Review) {
            throw new DomainRuleViolation('Only articles in review can be approved.', status: 409);
        }

        if (! (bool) config('social.self_approval', false) && $article->author_id !== null && $article->author_id === $approverId) {
            throw new DomainRuleViolation('Authors cannot approve their own article.', status: 409);
        }

        $article->status = ArticleStatus::Approved;
        $article->save();

        activity()
            ->performedOn($article)
            ->causedBy(auth()->user())
            ->withProperties(['note' => $note, 'approver_id' => $approverId])
            ->log('article.approved');

        return $article;
    }
}
