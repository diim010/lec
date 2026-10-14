<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Domain\Address\Address;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Tax\Application\Data\TaxableDocument;
use Modules\Tax\Application\Data\TaxableLine;
use Modules\Tax\Application\Data\TaxCustomerData;
use Modules\Tax\Domain\Enums\TaxCustomerType;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Modules\Tax\Domain\Models\TaxRate;

/**
 * Tax preview ("sandbox") input. Amounts are integers in minor units (ADR-0003).
 */
final class CalculateTaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', TaxRate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'price_mode' => ['required', Rule::enum(TaxMode::class)],
            'currency' => ['required', 'string', 'size:3'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.key' => ['required', 'string', 'max:64', 'distinct'],
            'lines.*.tax_class' => ['required', 'string', 'max:32'],
            'lines.*.amount' => ['required', 'integer'],
            'lines.*.discount' => ['nullable', 'integer', 'min:0'],
            'lines.*.quantity' => ['nullable', 'numeric'],
            'shipping' => ['nullable', 'array'],
            'shipping.key' => ['required_with:shipping', 'string', 'max:64'],
            'shipping.tax_class' => ['required_with:shipping', 'string', 'max:32'],
            'shipping.amount' => ['required_with:shipping', 'integer'],
            'document_discount' => ['nullable', 'integer', 'min:0'],
            'customer' => ['nullable', 'array'],
            'customer.type' => ['nullable', Rule::enum(TaxCustomerType::class)],
            'customer.tax_id' => ['nullable', 'string', 'max:64'],
            'customer.tax_id_status' => ['nullable', Rule::enum(TaxIdStatus::class)],
            'customer.customer_group_id' => ['nullable', 'integer'],
            'customer.company_id' => ['nullable', 'integer'],
            'customer.customer_id' => ['nullable', 'integer'],
            'destination' => ['required', 'array'],
            'destination.country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'destination.region_code' => ['nullable', 'string', 'max:10'],
            'destination.postcode' => ['nullable', 'string', 'max:20'],
            'origin' => ['nullable', 'array'],
            'origin.country_code' => ['required_with:origin', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'origin.region_code' => ['nullable', 'string', 'max:10'],
            'origin.postcode' => ['nullable', 'string', 'max:20'],
            'channel_id' => ['nullable', 'integer'],
        ];
    }

    public function toDocument(): TaxableDocument
    {
        $currency = strtoupper((string) $this->input('currency'));
        $money = fn (mixed $minor): Money => Money::ofMinor((int) $minor, $currency);
        $line = fn (array $row): TaxableLine => new TaxableLine(
            key: (string) $row['key'],
            taxClassCode: (string) $row['tax_class'],
            amount: $money($row['amount']),
            discount: isset($row['discount']) ? $money($row['discount']) : null,
            quantity: (string) ($row['quantity'] ?? '1'),
        );

        /** @var array<string, mixed> $customer */
        $customer = (array) $this->input('customer', []);

        return new TaxableDocument(
            priceMode: TaxMode::from((string) $this->input('price_mode')),
            currency: $currency,
            lines: array_map($line, array_values((array) $this->input('lines'))),
            customer: new TaxCustomerData(
                type: TaxCustomerType::tryFrom((string) ($customer['type'] ?? '')) ?? TaxCustomerType::Person,
                taxId: $customer['tax_id'] ?? null,
                taxIdStatus: TaxIdStatus::tryFrom((string) ($customer['tax_id_status'] ?? '')),
                customerGroupId: isset($customer['customer_group_id']) ? (int) $customer['customer_group_id'] : null,
                companyId: isset($customer['company_id']) ? (int) $customer['company_id'] : null,
                customerId: isset($customer['customer_id']) ? (int) $customer['customer_id'] : null,
            ),
            destination: Address::fromArray((array) $this->input('destination')),
            date: $this->filled('date') ? CarbonImmutable::parse((string) $this->input('date'))->startOfDay() : CarbonImmutable::today(),
            shipping: $this->filled('shipping.key') ? $line((array) $this->input('shipping')) : null,
            origin: $this->filled('origin.country_code') ? Address::fromArray((array) $this->input('origin')) : null,
            documentDiscount: $this->filled('document_discount') ? $money($this->input('document_discount')) : null,
        );
    }
}
