<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Post;

final class SubmitPostAction extends Action
{
    public function handle(Post $post): Post
    {
        if (! in_array($post->status, [PublicationStatus::Draft, PublicationStatus::Review, PublicationStatus::Failed], true)) {
            throw new DomainRuleViolation('Only draft, review or failed posts can be submitted for review.', status: 409);
        }

        $post->status = PublicationStatus::Review;
        $post->save();

        return $post;
    }
}
