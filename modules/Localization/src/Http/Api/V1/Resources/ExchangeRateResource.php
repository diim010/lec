<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Localization\Domain\Models\ExchangeRate;

/** @mixin ExchangeRate */
final class ExchangeRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'base' => $this->base_currency,
            'quote' => $this->quote_currency,
            'rate' => rtrim(rtrim((string) $this->rate, '0'), '.'),
            'source' => $this->source,
            'valid_from' => $this->valid_from->toIso8601String(),
            'fetched_at' => $this->fetched_at?->toIso8601String(),
        ];
    }
}
