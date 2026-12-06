<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Audience;

/** @mixin Audience */
final class AudienceResource extends JsonResource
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
            'description' => $this->getTranslation('description', app()->getLocale(), true),
            'names' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('name')),
            'descriptions' => $this->when($request->input('locales') === 'all', fn (): array => $this->getTranslations('description')),
            'locale' => $this->locale,
            'segment_codes' => $this->segment_codes,
            'include_keywords' => $this->include_keywords,
            'negative_keywords' => $this->negative_keywords,
            'consent_required' => $this->consent_required,
            'estimated_size' => $this->estimated_size,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
