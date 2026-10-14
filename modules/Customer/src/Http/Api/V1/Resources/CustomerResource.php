<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customer\Domain\Models\Customer;

/** @mixin Customer */
final class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'email' => $this->email,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'phone' => $this->phone,
            'locale' => $this->locale,
            'currency' => $this->currency,
            'tax_id' => $this->tax_id,
            'birth_date' => $this->birth_date?->toDateString(),
            'accepts_marketing' => $this->accepts_marketing,
            'marketing_consent_at' => $this->marketing_consent_at?->toIso8601String(),
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'anonymized_at' => $this->anonymized_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'group' => new CustomerGroupResource($this->whenLoaded('group')),
            'addresses' => AddressResource::collection($this->whenLoaded('addresses')),
        ];
    }
}
