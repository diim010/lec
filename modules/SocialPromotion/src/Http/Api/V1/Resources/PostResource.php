<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Post;

/** @mixin Post */
final class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $this->public_id,
            'slug' => $this->slug,
            'channel_id' => $this->whenLoaded('channel', fn () => $this->channel?->public_id, $this->channel?->public_id),
            'campaign_code' => $this->campaign_code,
            'audience_id' => $this->whenLoaded('audience', fn () => $this->audience?->public_id, $this->audience?->public_id),
            'title' => $this->getTranslation('title', $locale, true),
            'caption' => $this->getTranslation('caption', $locale, true),
            'titles' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('title')),
            'captions' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('caption')),
            'media' => $this->media,
            'link_url' => $this->link_url,
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => $this->utm_campaign,
            'utm_term' => $this->utm_term,
            'utm_content' => $this->utm_content,
            'status' => $this->status->value,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'published_external_id' => $this->published_external_id,
            'failure_reason' => $this->failure_reason,
            'estimated_reach' => $this->estimated_reach,
            'actual_reach' => $this->actual_reach,
            'impressions' => $this->impressions,
            'clicks' => $this->clicks,
            'engagements' => $this->engagements,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
