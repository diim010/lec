<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Contracts\PostPublisher;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\PublicationLog;
use Modules\SocialPromotion\Domain\ValueObjects\PostPublicationPayload;
use Throwable;

final class PublishPostAction extends Action
{
    public function __construct(private readonly PostPublisher $publisher) {}

    public function handle(Post $post, ?int $actorId = null): Post
    {
        if ((bool) config('social.kill_switch', false)) {
            throw new DomainRuleViolation('Publishing is paused by the kill switch.', status: 409);
        }

        if (! in_array($post->status, [PublicationStatus::Approved, PublicationStatus::Scheduled], true)) {
            throw new DomainRuleViolation('Only approved or scheduled posts can be published.', status: 409);
        }

        if ($post->approved_by === null || $post->approved_at === null) {
            throw new DomainRuleViolation('A post cannot be published without approval.', status: 409);
        }

        $channel = $post->channel;
        if ($channel === null || ! $channel->is_active || ! in_array($channel->status, ['active', 'draft'], true)) {
            throw new DomainRuleViolation('The channel is not available for publishing.', status: 409);
        }

        $link = Link::query()->where('post_id', $post->id)->first();
        $utm = $link instanceof Link ? (array) $link->utm : [];
        if ($link !== null) {
            $utm['utm_source'] ??= $channel->code;
            $utm['utm_medium'] ??= 'social';
            $utm['utm_campaign'] ??= $post->campaign_code;
            $utm['utm_content'] ??= $post->slug;
        }

        $payload = new PostPublicationPayload(
            postId: $post->public_id,
            channelCode: $channel->code,
            platform: $channel->platform,
            locale: $channel->locale,
            caption: (string) ($post->getTranslation('caption', $channel->locale, true) ?: ''),
            media: array_values((array) ($post->media ?? [])),
            utm: array_filter($utm, static fn (mixed $value): bool => is_string($value) && $value !== ''),
            linkUrl: $link instanceof Link ? (string) $link->target_url : null,
            scheduledAt: $post->scheduled_at?->toIso8601String(),
        );

        $post->status = PublicationStatus::Publishing;
        $post->save();

        try {
            $receipt = $this->publisher->publish($payload);
        } catch (Throwable $exception) {
            $error = mb_substr($exception->getMessage(), 0, 1000);

            PublicationLog::query()->create([
                'post_id' => $post->id,
                'channel_id' => $channel->id,
                'payload' => [
                    'post_id' => $payload->postId,
                    'channel_code' => $payload->channelCode,
                    'platform' => $payload->platform,
                    'locale' => $payload->locale,
                    'utm' => $payload->utm,
                    'link_url' => $payload->linkUrl,
                ],
                'status' => 'failed',
                'external_id' => null,
                'error' => $error,
            ]);

            $post->status = PublicationStatus::Failed;
            $post->failure_reason = 'publisher_exception: '.$error;
            $post->save();

            activity()->performedOn($post)->causedBy(auth()->user())->log('post.publish_failed');

            throw $exception;
        }

        PublicationLog::query()->create([
            'post_id' => $post->id,
            'channel_id' => $channel->id,
            'payload' => [
                'post_id' => $payload->postId,
                'channel_code' => $payload->channelCode,
                'platform' => $payload->platform,
                'locale' => $payload->locale,
                'utm' => $payload->utm,
                'link_url' => $payload->linkUrl,
            ],
            'status' => $receipt->successful ? 'success' : 'failed',
            'external_id' => $receipt->externalId,
            'error' => $receipt->error,
        ]);

        if (! $receipt->successful) {
            $post->status = PublicationStatus::Failed;
            $post->failure_reason = $receipt->error;
            $post->save();

            activity()->performedOn($post)->causedBy(auth()->user())->log('post.publish_failed');

            return $post;
        }

        $post->status = PublicationStatus::Published;
        $post->published_at = Carbon::now();
        $post->published_external_id = $receipt->externalId;
        $post->failure_reason = null;
        $post->save();

        activity()
            ->performedOn($post)
            ->causedBy(auth()->user())
            ->withProperties(['actor_id' => $actorId, 'external_id' => $receipt->externalId])
            ->log('post.published');

        return $post;
    }
}
