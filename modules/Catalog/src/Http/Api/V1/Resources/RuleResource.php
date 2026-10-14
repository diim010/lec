<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\OptionRule;

/** @mixin OptionRule */
final class RuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'type' => $this->type->value,
            'condition' => $this->condition,
            'target' => $this->target,
            'message' => $this->getTranslation('message', app()->getLocale(), true),
            'messages' => $this->when($request->routeIs('api.v1.admin.*'), fn () => $this->getTranslations('message')),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
        ];
    }
}
