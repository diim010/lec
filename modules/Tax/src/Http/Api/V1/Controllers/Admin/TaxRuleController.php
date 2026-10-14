<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Tax\Domain\Enums\TaxCustomerType;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Modules\Tax\Domain\Enums\TaxRuleType;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Http\Api\V1\Resources\TaxRuleResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<TaxRule> */
final class TaxRuleController extends CrudController
{
    protected string $model = TaxRule::class;

    protected string $resource = TaxRuleResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('type'), AllowedFilter::exact('is_active')];
    }

    protected function sorts(): array
    {
        return ['priority', 'name', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'priority';
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:255'],
            'type' => [$required, Rule::enum(TaxRuleType::class)],
            'conditions' => ['sometimes', 'array:customer_type,tax_id_status,seller_country_ne_buyer,both_in,buyer_outside,zone_ids,class_codes,channel_ids,customer_group_ids,has_exemption_certificate'],
            'conditions.customer_type' => ['nullable', Rule::enum(TaxCustomerType::class)],
            'conditions.tax_id_status' => ['nullable', Rule::enum(TaxIdStatus::class)],
            'conditions.seller_country_ne_buyer' => ['nullable', 'boolean'],
            'conditions.both_in' => ['nullable', Rule::in(['EU'])],
            'conditions.buyer_outside' => ['nullable', Rule::in(['EU'])],
            'conditions.zone_ids' => ['nullable', 'array'],
            'conditions.zone_ids.*' => ['integer'],
            'conditions.class_codes' => ['nullable', 'array'],
            'conditions.class_codes.*' => ['string', 'max:32'],
            'conditions.channel_ids' => ['nullable', 'array'],
            'conditions.channel_ids.*' => ['integer'],
            'conditions.customer_group_ids' => ['nullable', 'array'],
            'conditions.customer_group_ids.*' => ['integer'],
            'conditions.has_exemption_certificate' => ['nullable', 'boolean'],
            'action' => ['sometimes', 'array:rate,reverse_charge'],
            'action.rate' => [Rule::requiredIf(fn (): bool => request()->input('type') === TaxRuleType::RateOverride->value), 'nullable', 'numeric', 'between:0,100'],
            'action.reverse_charge' => ['nullable', 'boolean'],
            'legal_note' => ['nullable', 'array'],
            'legal_note.*' => ['nullable', 'string', 'max:500'],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
            'stop_processing' => ['sometimes', 'boolean'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after:valid_from'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
