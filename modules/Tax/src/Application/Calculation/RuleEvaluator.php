<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Modules\Tax\Domain\Models\TaxExemptionCertificate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\ValueObjects\EuCountries;

/**
 * Matches a rule's JSON conditions (all must hold; blank/false conditions are ignored) and
 * resolves what the rule does to a line.
 *
 * Supported conditions: customer_type, tax_id_status, seller_country_ne_buyer, both_in (EU),
 * buyer_outside (EU), zone_ids, class_codes, channel_ids, customer_group_ids, has_exemption_certificate.
 */
final class RuleEvaluator
{
    public function matches(TaxRule $rule, RuleContext $ctx, string $classCode): bool
    {
        $c = $rule->conditions;

        if (filled($c['customer_type'] ?? null) && $ctx->customer->type->value !== $c['customer_type']) {
            return false;
        }

        if ($this->dependsOnBusinessTaxId($rule) && ! $this->hasTaxIdAndOrigin($ctx)) {
            return false;
        }

        if (filled($c['tax_id_status'] ?? null) && $ctx->customer->taxIdStatus?->value !== $c['tax_id_status']) {
            return false;
        }

        if (($c['seller_country_ne_buyer'] ?? false) && ($ctx->sellerCountry === null || $ctx->sellerCountry === $ctx->buyerCountry)) {
            return false;
        }

        if (filled($c['both_in'] ?? null) && ! $this->bothIn((string) $c['both_in'], $ctx)) {
            return false;
        }

        if (filled($c['buyer_outside'] ?? null) && ($c['buyer_outside'] === 'EU') && EuCountries::contains($ctx->buyerCountry)) {
            return false;
        }

        if (! $this->inList($c['zone_ids'] ?? [], $ctx->zoneIds, intersect: true)
            || ! $this->inList($c['class_codes'] ?? [], $classCode)
            || ! $this->inList($c['channel_ids'] ?? [], $ctx->channelId)
            || ! $this->inList($c['customer_group_ids'] ?? [], $ctx->customerGroupId)) {
            return false;
        }

        if (($c['has_exemption_certificate'] ?? false) && ! $this->hasCertificate($ctx, $classCode)) {
            return false;
        }

        return true;
    }

    public function outcome(TaxRule $rule): TaxRuleOutcome
    {
        $action = $rule->action;
        $rate = filled($action['rate'] ?? null) ? (string) $action['rate'] : '0';

        return new TaxRuleOutcome(
            rate: $rate,
            reverseCharge: $rule->type->isReverseCharge() || (bool) ($action['reverse_charge'] ?? false),
        );
    }

    /**
     * Reverse charge and any rule keyed on the tax id status trust a business tax id, so they never match a
     * bare asserted status: a non-empty tax id and the seller's (origin) country must accompany it.
     */
    private function dependsOnBusinessTaxId(TaxRule $rule): bool
    {
        return $rule->type->isReverseCharge()
            || (bool) ($rule->action['reverse_charge'] ?? false)
            || filled($rule->conditions['tax_id_status'] ?? null);
    }

    private function hasTaxIdAndOrigin(RuleContext $ctx): bool
    {
        return trim((string) $ctx->customer->taxId) !== '' && filled($ctx->sellerCountry);
    }

    private function bothIn(string $area, RuleContext $ctx): bool
    {
        return $area === 'EU' && EuCountries::contains($ctx->sellerCountry) && EuCountries::contains($ctx->buyerCountry);
    }

    /**
     * An empty list means "no restriction".
     *
     * @param  list<int>|int|string|null  $actual
     */
    private function inList(mixed $allowed, array|int|string|null $actual, bool $intersect = false): bool
    {
        if (! is_array($allowed) || $allowed === []) {
            return true;
        }

        if ($intersect) {
            return array_intersect(array_map('intval', $allowed), (array) $actual) !== [];
        }

        return $actual !== null && in_array($actual, $allowed, false);
    }

    private function hasCertificate(RuleContext $ctx, string $classCode): bool
    {
        return collect($ctx->certificates)->contains(function (TaxExemptionCertificate $cert) use ($ctx, $classCode): bool {
            $zones = array_map('intval', $cert->zone_ids);
            $classes = $cert->class_codes;

            return ($zones === [] || array_intersect($zones, $ctx->zoneIds) !== [])
                && ($classes === [] || in_array($classCode, $classes, true));
        });
    }
}
