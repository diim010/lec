<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Post;

final class SchedulePostAction extends Action
{
    public function handle(Post $post, Carbon $scheduledAt): Post
    {
        if (! in_array($post->status, [PublicationStatus::Approved, PublicationStatus::Scheduled], true)) {
            throw new DomainRuleViolation('Only approved posts can be scheduled.', status: 409);
        }

        if ($post->approved_by === null || $post->approved_at === null) {
            throw new DomainRuleViolation('A post cannot be scheduled without approval.', status: 409);
        }

        if ((bool) config('social.kill_switch', false)) {
            throw new DomainRuleViolation('Publishing is paused by the kill switch.', status: 409);
        }

        if ($scheduledAt->lessThanOrEqualTo(Carbon::now())) {
            throw new DomainRuleViolation('Posts must be scheduled in the future.', status: 422);
        }

        $post->status = PublicationStatus::Scheduled;
        $post->scheduled_at = $scheduledAt;
        $post->save();

        return $post;
    }
}
