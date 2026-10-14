<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tax\Domain\Models\TaxRule;

/** @mixin TaxRule */
final class TaxRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'type' => $this->type->value,
            'conditions' => (object) $this->conditions,
            'action' => (object) $this->action,
            'legal_note' => $this->getTranslations('legal_note'),
            'priority' => $this->priority,
            'stop_processing' => $this->stop_processing,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'is_active' => $this->is_active,
        ];
    }
}
