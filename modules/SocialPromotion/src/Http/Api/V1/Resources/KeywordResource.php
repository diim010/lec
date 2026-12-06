<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SocialPromotion\Domain\Models\Keyword;

/** @mixin Keyword */
final class KeywordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'phrase' => $this->phrase,
            'normalized' => $this->normalized,
            'locale' => $this->locale,
            'match_type' => $this->match_type->value,
            'intent' => $this->intent->value,
            'topic' => $this->topic,
            'weight' => $this->weight,
            'usage_count' => $this->usage_count,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
