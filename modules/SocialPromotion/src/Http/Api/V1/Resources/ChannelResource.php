<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Channel;

/** @mixin Channel */
final class ChannelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'names' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('name')),
            'platform' => $this->platform,
            'status' => $this->status,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'reach_factor' => $this->reach_factor,
            'base_url' => $this->base_url,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
