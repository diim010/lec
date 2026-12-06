<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Post;

final class ApprovePostAction extends Action
{
    public function handle(Post $post, int $approverId, ?string $note = null): Post
    {
        if ($post->status !== PublicationStatus::Review) {
            throw new DomainRuleViolation('Only posts in review can be approved.', status: 409);
        }

        $missing = [];
        if (! $post->channel_id) {
            $missing[] = 'channel';
        }
        if (
            blank($post->campaign_code)
            || ! Campaign::query()->where('code', $post->campaign_code)->exists()
        ) {
            $missing[] = 'campaign';
        }
        if (! $post->audience_id) {
            $missing[] = 'audience';
        }
        if ($post->keywords()->count() === 0) {
            $missing[] = 'keywords';
        }
        if (blank($post->link_url)) {
            $missing[] = 'tracked link';
        }

        if ($missing !== []) {
            throw new DomainRuleViolation('Post is not ready for approval: '.implode(', ', $missing).'.', status: 422);
        }

        if (! (bool) config('social.self_approval', false) && $post->created_by !== null && $post->created_by === $approverId) {
            throw new DomainRuleViolation('Authors cannot approve their own posts.', status: 409);
        }

        $post->status = PublicationStatus::Approved;
        $post->approved_by = $approverId;
        $post->approved_at = Carbon::now();
        $post->approval_note = $note;
        $post->save();

        activity()
            ->performedOn($post)
            ->causedBy(auth()->user())
            ->withProperties(['approver_id' => $approverId, 'note' => $note])
            ->log('post.approved');

        return $post;
    }
}
