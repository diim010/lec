<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Services\ReachForecastCalculator;
use Modules\SocialPromotion\Domain\Services\TargetUrlGuard;

final class UpsertPostAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Post $post, array $data, ?int $creatorId = null): Post
    {
        $attributes = Arr::only($data, [
            'slug', 'channel_id', 'campaign_code', 'audience_id', 'title', 'caption', 'media', 'link_url',
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        ]);

        $post ??= new Post;
        $channelId = (int) ($attributes['channel_id'] ?? $post->channel_id ?? 0);
        $channel = Channel::query()->find($channelId);
        if ($channel === null || ! $channel->is_active || $channel->status === 'disabled') {
            throw new DomainRuleViolation('Posts require an active channel.', status: 422);
        }

        $linkUrl = (string) ($attributes['link_url'] ?? $post->link_url ?? '');
        if ($linkUrl !== '') {
            $guard = new TargetUrlGuard((array) config('social.allowed_hosts', []));
            if (! $guard->allows($linkUrl)) {
                throw new DomainRuleViolation('Link target host is not allowlisted.', status: 422);
            }
        }

        if (! isset($attributes['slug']) && ! $post->exists) {
            do {
                $slug = Str::lower(Str::random(12));
            } while (Post::query()->withTrashed()->where('slug', $slug)->exists());

            $attributes['slug'] = $slug;
        }
        $post->fill($attributes);

        if (! $post->exists) {
            $post->created_by = $creatorId;
        }

        $audience = $post->audience_id ? Audience::query()->find($post->audience_id) : null;
        $keywordIds = array_values(array_filter(array_map('intval', (array) ($data['keyword_ids'] ?? []))));
        $keywordScore = min(100, count($keywordIds) * 20);
        $forecast = (new ReachForecastCalculator)->forecast(
            audienceSize: $audience instanceof Audience ? (int) $audience->estimated_size : 0,
            reachFactorBasisPoints: (int) $channel->reach_factor,
            keywordScore: $keywordScore,
        );
        $post->estimated_reach = $forecast->estimatedReach;
        $post->save();

        if (array_key_exists('keyword_ids', $data)) {
            $post->keywords()->sync($keywordIds);
        }

        if ($linkUrl !== '') {
            $existingLink = Link::query()->where('post_id', $post->id)->first();
            $slug = $existingLink instanceof Link ? (string) $existingLink->slug : $this->newLinkSlug();
            Link::query()->updateOrCreate(
                ['post_id' => $post->id],
                [
                    'slug' => $slug,
                    'target_url' => $linkUrl,
                    'utm' => [
                        'utm_source' => $post->utm_source ?: $channel->code,
                        'utm_medium' => $post->utm_medium ?: 'social',
                        'utm_campaign' => $post->utm_campaign ?: $post->campaign_code,
                        'utm_term' => $post->utm_term,
                        'utm_content' => $post->utm_content ?: $post->slug,
                    ],
                    'is_active' => true,
                ],
            );
        } else {
            Link::query()
                ->where('post_id', $post->id)
                ->update(['is_active' => false]);
        }

        return $post;
    }

    private function newLinkSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(10));
        } while (Link::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
