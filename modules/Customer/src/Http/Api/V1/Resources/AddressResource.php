<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customer\Domain\Models\Address;

/** @mixin Address */
final class AddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'label' => $this->label,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'company' => $this->company,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'region_code' => $this->region_code,
            'postcode' => $this->postcode,
            'country_code' => $this->country_code,
            'phone' => $this->phone,
            'tax_id' => $this->tax_id,
            'is_default_billing' => $this->is_default_billing,
            'is_default_shipping' => $this->is_default_shipping,
        ];
    }
}
