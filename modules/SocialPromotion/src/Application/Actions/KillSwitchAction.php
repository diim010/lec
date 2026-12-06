<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Post;

final class KillSwitchAction extends Action
{
    /**
     * Immediate, auditable stop for planned publications. In-flight work is
     * moved to failed with an explicit reason so it can be verified manually.
     *
     * @return array{channels: int, posts: int}
     */
    public function handle(): array
    {
        return DB::transaction(function (): array {
            $channels = Channel::query()->where('is_active', true)->get();
            foreach ($channels as $channel) {
                $channel->is_active = false;
                $channel->status = 'paused';
                $channel->save();
            }

            $posts = Post::query()
                ->whereIn('status', [PublicationStatus::Scheduled, PublicationStatus::Publishing])
                ->get();

            foreach ($posts as $post) {
                $post->status = PublicationStatus::Failed;
                $post->failure_reason = 'kill_switch';
                $post->save();
            }

            activity()
                ->causedBy(auth()->user())
                ->withProperties(['channels' => $channels->count(), 'posts' => $posts->count()])
                ->log('social.kill_switch');

            return ['channels' => $channels->count(), 'posts' => $posts->count()];
        });
    }
}
