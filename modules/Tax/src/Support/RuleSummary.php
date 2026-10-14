<?php

declare(strict_types=1);

namespace Modules\Tax\Support;

use Modules\Tax\Domain\Enums\TaxCustomerType;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Modules\Tax\Domain\Models\TaxRule;

/**
 * Human-readable chips for a rule's conditions ("B2B", "Valid VAT ID", "EU → EU").
 */
final class RuleSummary
{
    /**
     * @return list<string>
     */
    public static function conditions(TaxRule $rule): array
    {
        $c = $rule->conditions;
        $chips = [];

        if (filled($c['customer_type'] ?? null)) {
            $chips[] = __('tax::rules.chips.customer_type.'.$c['customer_type']);
        }

        if (filled($c['tax_id_status'] ?? null)) {
            $chips[] = __('tax::rules.chips.tax_id_status.'.$c['tax_id_status']);
        }

        if ($c['seller_country_ne_buyer'] ?? false) {
            $chips[] = __('tax::rules.chips.cross_border');
        }

        if (filled($c['both_in'] ?? null)) {
            $chips[] = __('tax::rules.chips.both_in', ['area' => $c['both_in']]);
        }

        if (filled($c['buyer_outside'] ?? null)) {
            $chips[] = __('tax::rules.chips.buyer_outside', ['area' => $c['buyer_outside']]);
        }

        if ($c['has_exemption_certificate'] ?? false) {
            $chips[] = __('tax::rules.chips.certificate');
        }

        if (! empty($c['zone_ids'])) {
            $chips[] = __('tax::rules.chips.zones', ['count' => count($c['zone_ids'])]);
        }

        if (! empty($c['class_codes'])) {
            $chips[] = __('tax::rules.chips.classes', ['classes' => implode(', ', $c['class_codes'])]);
        }

        return $chips === [] ? [__('tax::rules.chips.always')] : $chips;
    }

    /**
     * @return array<string, string>
     */
    public static function customerTypeOptions(): array
    {
        return array_combine(
            array_map(fn (TaxCustomerType $t): string => $t->value, TaxCustomerType::cases()),
            array_map(fn (TaxCustomerType $t): string => __('tax::enums.customer_type.'.$t->value), TaxCustomerType::cases()),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function taxIdStatusOptions(): array
    {
        return array_combine(
            array_map(fn (TaxIdStatus $s): string => $s->value, TaxIdStatus::cases()),
            array_map(fn (TaxIdStatus $s): string => __('tax::enums.tax_id_status.'.$s->value), TaxIdStatus::cases()),
        );
    }
}
