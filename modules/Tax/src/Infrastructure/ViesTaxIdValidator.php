<?php

declare(strict_types=1);

namespace Modules\Tax\Infrastructure;

use Illuminate\Support\Facades\Http;
use Modules\Tax\Application\Data\TaxIdValidationResult;
use Modules\Tax\Domain\Contracts\TaxIdValidator;
use Modules\Tax\Domain\Enums\TaxIdStatus;
use Throwable;

/**
 * EU VAT number check through the VIES REST API (enabled with TAX_VIES_ENABLED=true).
 * Outages and member-state downtime map to "unavailable" — never to "invalid".
 */
final class ViesTaxIdValidator implements TaxIdValidator
{
    public function validate(string $countryCode, string $taxId): TaxIdValidationResult
    {
        $country = strtoupper($countryCode) === 'GR' ? 'EL' : strtoupper($countryCode);
        $number = strtoupper((string) preg_replace('/[\s.\-]/', '', $taxId));
        $number = str_starts_with($number, $country) ? substr($number, strlen($country)) : $number;

        if ($number === '') {
            return new TaxIdValidationResult(TaxIdStatus::Invalid);
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('tax.vies.timeout', 8))
                ->get(rtrim((string) config('tax.vies.url'), '/')."/ms/{$country}/vat/{$number}");
        } catch (Throwable) {
            return TaxIdValidationResult::unavailable();
        }

        if ($response->failed()) {
            return TaxIdValidationResult::unavailable();
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];
        $userError = strtoupper((string) ($body['userError'] ?? 'VALID'));

        if (! in_array($userError, ['VALID', 'INVALID'], true) || ! array_key_exists('isValid', $body)) {
            return new TaxIdValidationResult(TaxIdStatus::Unavailable, raw: $body);
        }

        $valid = (bool) $body['isValid'];
        $text = fn (string $key): ?string => isset($body[$key]) && $body[$key] !== '---' ? trim((string) $body[$key]) : null;

        return new TaxIdValidationResult(
            status: $valid ? TaxIdStatus::Valid : TaxIdStatus::Invalid,
            name: $valid ? $text('name') : null,
            address: $valid ? $text('address') : null,
            raw: $body,
        );
    }
}
