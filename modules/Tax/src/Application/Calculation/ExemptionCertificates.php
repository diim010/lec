<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Carbon\CarbonImmutable;
use Modules\Tax\Application\Data\TaxCustomerData;
use Modules\Tax\Domain\Enums\CertificateStatus;
use Modules\Tax\Domain\Models\TaxExemptionCertificate;

final class ExemptionCertificates
{
    /**
     * Approved certificates in force on the date for the customer and/or their company.
     *
     * @return list<TaxExemptionCertificate>
     */
    public function forCustomer(TaxCustomerData $customer, CarbonImmutable $date): array
    {
        if ($customer->customerId === null && $customer->companyId === null) {
            return [];
        }

        $day = $date->toDateString();

        return TaxExemptionCertificate::query()
            ->where('status', CertificateStatus::Approved->value)
            ->whereDate('valid_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>', $day))
            ->where(function ($q) use ($customer): void {
                $q->when($customer->customerId, fn ($w, int $id) => $w->orWhere(fn ($x) => $x->where('subject_type', 'customer')->where('subject_id', $id)))
                    ->when($customer->companyId, fn ($w, int $id) => $w->orWhere(fn ($x) => $x->where('subject_type', 'company')->where('subject_id', $id)));
            })
            ->get()
            ->all();
    }
}
