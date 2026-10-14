<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\Option;

/** @mixin Option */
final class OptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'names' => $this->when($request->input('locales') === 'all', fn () => $this->getTranslations('name')),
            'help_text' => $this->getTranslation('help_text', app()->getLocale(), true),
            'type' => $this->type->value,
            'config' => (object) $this->config,
            'is_active' => $this->is_active,
            'sort' => $this->sort,
            'values' => OptionValueResource::collection($this->whenLoaded('values')),
        ];
    }
}
